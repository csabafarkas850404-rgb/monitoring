<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Support\AtomicCounter;
use App\Support\AuditContext;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Egyszer használatos SMS-kód egy telefonszám birtoklásának igazolására -
 * SMS-es belépésnél/regisztrációnál (App\Http\Controllers\Auth\
 * PhoneLoginController) és a fiókhoz adott szám ellenőrzésénél
 * (App\Http\Controllers\AccountPhoneController). Lásd config/login.php 'sms'.
 *
 * Mint az IdentityConfirmationCodeService: a kód csak hash-elve, a cache-ben (Redis) él, a
 * kulcsban a telefonszám is csak hash-elve szerepel. Kódonként legfeljebb
 * 'max_attempts' ellenőrzés futhat: a számláló atomi (RateLimiter, Redis
 * INCR), és az ellenőrzés ELŐTT nő - párhuzamos kérésekkel sem lehet több
 * tippet leadni. A hibás próbálkozás nem hosszabbítja meg a kód
 * élettartamát.
 *
 * A kód a kérőhöz kötődik: telefonszámonként, kötésenként (a weben a session,
 * az API-n a challenge_id) és célonként (PhoneCodePurpose) külön kód él, saját próbálkozás-számlálóval és
 * újraküldési várakozással (a session egy véletlen azonosítót kap, lásd
 * requester()). Aki egy idegen számára kér kódot, az így a szám
 * tulajdonosának a kódját nem írja felül, és a hibás tippjeivel sem égeti el.
 *
 * A költség (és az SMS pumping) elleni védelem: újraküldési várakozás és
 * kétszintű napi limit (a route-okon IP-alapú throttle és captcha is van).
 * A telefonszám + IP szerinti limit ('daily_limit_per_phone_and_ip') az
 * egyetlen helyről jövő küldözgetést állítja meg, így egy idegen nem
 * zárhatja ki a szám tulajdonosát az SMS-es belépésből. A telefonszámonkénti
 * összesített limit ('daily_limit_per_phone') a költségvédelem: ezt csak
 * több IP-ről, minden SMS-hez egy captchát megoldva lehet kimeríteni.
 * A harmadik szint a globális megszakító ('global_hourly_limit',
 * 'global_daily_limit'): az összes SMS-re, számtól és IP-től függetlenül - a sok
 * számra, sok IP-ről érkező SMS pumping költségplafonja.
 * Ára: egy számra naponta legfeljebb 'daily_limit_per_phone' kód megy ki,
 * mindegyikre 'max_attempts' tipp jut.
 */
class PhoneCodeService
{
    use DispatchesAuthAudit;

    /**
     * Az SMS-kódos audit-események (phone_code_*) auditable_type-ja - a
     * telefonszámhoz nem mindig tartozik user (belépésnél ismeretlen szám),
     * ezért a sikertelen belépésekhez hasonlóan logikai "AuthEvent" alatt,
     * a szám HMAC-hash-ével (users.phone_hash) azonosítva kerülnek a naplóba.
     */
    public const string AUDIT_ID_PREFIX = 'phone:';

    private const string REQUESTER_SESSION_KEY = 'phone_code_requester';

    public function __construct(
        private SmsSender $smsSender,
        private AuditContext $auditContext,
    ) {}

    /**
     * @param  string  $phoneNumber  E.164 formátum
     */
    public function sendCode(string $phoneNumber, Session|string $binding, PhoneCodePurpose $purpose): PhoneCodeSendStatus
    {
        // Élesben a "log" driver nem küld SMS-t, a kódot pedig a naplóba írná: a
        // user nem kapna kódot, a kód viszont olvasható maradna a logokban. A
        // kérés ezért a többi (számláló, kód, cache) érintése ELŐTT ugyanúgy
        // "az SMS átmenetileg nem elérhető" állapotot kap, mint a globális
        // megszakítónál - nem hamis "kód elküldve".
        if (app()->isProduction() && config('login.sms.driver') === 'log') {
            $this->reportLogDriverInProductionOnce();

            return PhoneCodeSendStatus::GloballyUnavailable;
        }

        $requester = $this->requester($binding, $purpose);

        if ($this->secondsUntilResend($phoneNumber, $requester) > 0) {
            return PhoneCodeSendStatus::ResendWait;
        }

        // Az újraküldési várakozás atomi foglalása: két egyidejű kérés (dupla
        // kattintás, párhuzamos script) a fenti olvasásnál még mindkettő
        // "mehet"-et látna, és két SMS menne ki. A Cache::add() közül csak
        // az egyik nyer. (0 másodperces várakozásnál nincs mit foglalni.)
        $resendSeconds = (int) config('login.sms.resend_seconds');
        $resendReservationKey = $this->resendReservationKey($phoneNumber, $requester);

        if ($resendSeconds > 0 && ! Cache::add($resendReservationKey, true, $resendSeconds)) {
            return PhoneCodeSendStatus::ResendWait;
        }

        $phoneHash = PhoneNumber::hash($phoneNumber);
        $dailyLimits = [
            'phone_and_ip' => ['phone_code_daily_ip:'.$phoneHash.':'.sha1((string) $this->auditContext->ipAddress()), (int) config('login.sms.daily_limit_per_phone_and_ip')],
            'phone' => ['phone_code_daily:'.$phoneHash, (int) config('login.sms.daily_limit_per_phone')],
        ];

        // Atomi számlálás: előbb nő a számláló, és a megnövelt értéket vetjük
        // össze a limittel (a korábbi "tooManyAttempts(), majd hit()" között
        // párhuzamos kérésekkel a limit túlléphető volt). Az elutasított
        // kérés a már megnövelt számlálókat visszacsökkenti, így - mint eddig
        // - nem fogyaszt a keretből; a számonkénti keretet pedig el sem éri,
        // ha már a szám + IP keret elfogyott (egy idegen IP-ről érkező
        // próbálkozások ne égessék el a tulajdonos keretét).
        $hitKeys = [];

        foreach ($dailyLimits as $limit => [$key, $maxSends]) {
            $hitKeys[] = $key;

            if (RateLimiter::hit($key, 86400) > $maxSends) {
                foreach ($hitKeys as $hitKey) {
                    RateLimiter::decrement($hitKey, 86400);
                }
                Cache::forget($resendReservationKey);

                // Ismétlődő limit-túllépés SMS pumpingra (költséges, tömeges
                // SMS-küldetésre) vagy egy szám elleni zaklatásra utalhat.
                $this->audit($phoneNumber, 'phone_code_daily_limit', ['limit' => $limit]);

                return PhoneCodeSendStatus::DailyLimitReached;
            }
        }

        // Globális megszakító: a számonkénti limitek sok számra, sok IP-ről nem
        // állítják meg az SMS pumpingot - ez az összes küldésnek szab felső
        // korlátot. Az elutasítás ugyanúgy visszaadja a fenti számlálókat.
        $exceededGlobalWindow = $this->exceededGlobalLimit();

        if ($exceededGlobalWindow !== null) {
            foreach ($hitKeys as $hitKey) {
                RateLimiter::decrement($hitKey, 86400);
            }
            Cache::forget($resendReservationKey);

            $this->audit($phoneNumber, 'phone_code_global_limit', ['limit' => $exceededGlobalWindow]);
            $this->reportGlobalLimitOnce($exceededGlobalWindow);

            return PhoneCodeSendStatus::GloballyUnavailable;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttlMinutes = (int) config('login.sms.ttl_minutes');

        Cache::put($this->codeKey($phoneNumber, $requester), Hash::make($code), now()->addMinutes($ttlMinutes));
        Cache::put($this->sentAtKey($phoneNumber, $requester), now()->getTimestamp(), now()->addMinutes($ttlMinutes));
        RateLimiter::clear($this->attemptsKey($phoneNumber, $requester));

        $this->smsSender->send($phoneNumber, __('auth.phone_login.sms_message', [
            'code' => $code,
            'app' => config('app.name'),
            'minutes' => $ttlMinutes,
        ]));

        $this->audit($phoneNumber, 'phone_code_sent');

        return PhoneCodeSendStatus::Sent;
    }

    /**
     * A globális SMS-keret növelése és ellenőrzése egyetlen Redis-körben (óránkénti
     * és napi számláló egy Lua-scriptben, lásd AtomicCounter::incrementMany()).
     * A kulcsok közös {sms-global} hash-tag-je azonos slotot ad cluster módban.
     * Az ablakok UTC-s óra/nap szerintiek. Null, ha a küldés mehet (vagy mindkét
     * limit 0 = kikapcsolva); különben az átlépett ablak ('hourly' vagy 'daily').
     */
    private function exceededGlobalLimit(): ?string
    {
        $limits = [
            'hourly' => ['sms_global_hourly:{sms-global}:'.now()->utc()->format('YmdH'), (int) config('login.sms.global_hourly_limit'), now()->utc()->endOfHour()->addMinute()],
            'daily' => ['sms_global_daily:{sms-global}:'.now()->utc()->format('Ymd'), (int) config('login.sms.global_daily_limit'), now()->utc()->endOfDay()->addMinute()],
        ];
        $limits = array_filter($limits, fn (array $limit): bool => $limit[1] > 0);

        if ($limits === []) {
            return null;
        }

        $counts = AtomicCounter::incrementMany(array_combine(
            array_column($limits, 0),
            array_column($limits, 2),
        ));

        foreach ($limits as $window => [$key, $maxSends]) {
            if ($counts[$key] > $maxSends) {
                // Az elutasított kísérlet ne fogyassza a keretet: a számlálók a
                // ténylegesen kiküldött SMS-eket mérik. Enélkül egy órás roham
                // elutasított kérései a napi keretet is felélnék, és a küldés a
                // nap végéig leállna, holott csak az órás keretnyi SMS ment ki.
                foreach (array_keys($counts) as $countedKey) {
                    Cache::decrement($countedKey);
                }

                return $window;
            }
        }

        return null;
    }

    /**
     * Óránként egyszer jelez a hibajelentőn át, hogy élesben SMS_DRIVER=log van
     * beállítva, miközben az SMS-es belépés be van kapcsolva (konfigurációs hiba:
     * SMS_DRIVER=sns kell).
     */
    private function reportLogDriverInProductionOnce(): void
    {
        if (! Cache::add('sms_log_driver_in_production_reported', true, now()->addHour())) {
            return;
        }

        report(new RuntimeException('Az SMS-es belépés be van kapcsolva, de élesben az SMS_DRIVER "log": nem megy ki SMS, és a kódot sem naplózzuk. Állítsd az SMS_DRIVER-t "sns"-re (lásd config/login.php).'));
    }

    /**
     * Óránként ablakonként egyszer jelez a hibajelentőn át, hogy a globális
     * SMS-megszakító működésbe lépett (támadás vagy a limit túl alacsony).
     */
    private function reportGlobalLimitOnce(string $window): void
    {
        if (! Cache::add('sms_global_limit_reported:'.$window, true, now()->addHour())) {
            return;
        }

        report(new RuntimeException(sprintf(
            'A globális SMS-megszakító működésbe lépett (%s limit: %d). SMS pumping támadás vagy túl alacsony keret - amíg az ablak le nem jár, nem megy SMS (login.sms.global_%s_limit).',
            $window,
            (int) config('login.sms.global_'.$window.'_limit'),
            $window,
        )));
    }

    public function resendSecondsRemaining(string $phoneNumber, Session|string $binding, PhoneCodePurpose $purpose): int
    {
        return $this->secondsUntilResend($phoneNumber, $this->requester($binding, $purpose));
    }

    /**
     * Csak az ugyanahhoz a kötéshez (session vagy challenge_id), ugyanerre a
     * célra kért kódot fogadja el. Sikeres ellenőrzésnél a kód elhasználódik
     * (törlődik).
     */
    public function verifyCode(string $phoneNumber, string $code, Session|string $binding, PhoneCodePurpose $purpose): bool
    {
        $requester = $this->requester($binding, $purpose);
        $codeHash = Cache::get($this->codeKey($phoneNumber, $requester));

        if ($codeHash === null) {
            return false;
        }

        $attempt = RateLimiter::hit($this->attemptsKey($phoneNumber, $requester), (int) config('login.sms.ttl_minutes') * 60);

        if ($attempt > (int) config('login.sms.max_attempts')) {
            Cache::forget($this->codeKey($phoneNumber, $requester));
            $this->audit($phoneNumber, 'phone_code_attempts_exhausted');

            return false;
        }

        if (! Hash::check(preg_replace('/\s+/', '', $code), $codeHash)) {
            $this->audit($phoneNumber, 'phone_code_failed', ['attempt' => $attempt]);

            return false;
        }

        Cache::forget($this->codeKey($phoneNumber, $requester));
        Cache::forget($this->sentAtKey($phoneNumber, $requester));
        Cache::forget($this->resendReservationKey($phoneNumber, $requester));
        RateLimiter::clear($this->attemptsKey($phoneNumber, $requester));

        return true;
    }

    private function secondsUntilResend(string $phoneNumber, string $requester): int
    {
        $sentAt = Cache::get($this->sentAtKey($phoneNumber, $requester));

        return $sentAt === null ? 0 : max(0, (int) config('login.sms.resend_seconds') - (now()->getTimestamp() - $sentAt));
    }

    /**
     * A kódot kérő azonosítója. A kötés (binding) kétféle lehet:
     * - Session (web): sessionönként és célonként egy véletlen érték. A
     *   sessionben él, így a belépéskori session-csere után is megmarad,
     *   kijelentkezéskor elvész.
     * - string (mobil API): a szerver által kiadott challenge_id. Az API
     *   állapotmentes, a session szerepét ez az azonosító veszi át: csak az
     *   a kliens ellenőrizhet kódot, amelyik a challenge_id-t kapta.
     */
    private function requester(Session|string $binding, PhoneCodePurpose $purpose): string
    {
        if (is_string($binding)) {
            return $purpose->value.':challenge:'.$binding;
        }

        $session = $binding;
        $sessionKey = self::REQUESTER_SESSION_KEY.'.'.$purpose->value;
        $token = $session->get($sessionKey);

        if (! is_string($token)) {
            $token = Str::random(40);
            $session->put($sessionKey, $token);
        }

        return $purpose->value.':'.$token;
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function audit(string $phoneNumber, string $event, array $newValues = []): void
    {
        $this->dispatchAuthAudit(
            auditableType: 'AuthEvent',
            auditableId: self::AUDIT_ID_PREFIX.PhoneNumber::hash($phoneNumber),
            event: $event,
            userId: $this->auditContext->userId(),
            ipAddress: $this->auditContext->ipAddress(),
            newValues: ['phone_masked' => PhoneNumber::mask($phoneNumber), ...$newValues],
        );
    }

    private function codeKey(string $phoneNumber, string $requester): string
    {
        return 'phone_code:'.PhoneNumber::hash($phoneNumber).':'.$requester;
    }

    private function attemptsKey(string $phoneNumber, string $requester): string
    {
        return 'phone_code_attempts:'.PhoneNumber::hash($phoneNumber).':'.$requester;
    }

    private function resendReservationKey(string $phoneNumber, string $requester): string
    {
        return 'phone_code_resend_reservation:'.PhoneNumber::hash($phoneNumber).':'.$requester;
    }

    private function sentAtKey(string $phoneNumber, string $requester): string
    {
        return 'phone_code_sent_at:'.PhoneNumber::hash($phoneNumber).':'.$requester;
    }
}
