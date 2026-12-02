<?php

namespace App\Services;

use App\Enums\EventInvitePlan;
use App\Enums\Role;
use App\Enums\SubscriptionPlan;
use App\Exceptions\InvalidQrCodeException;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MaxQrInvitationsReachedException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\MonthlyQrInvitationLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserRestrictedException;
use App\Models\User;
use App\Support\AtomicCounter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class QrService
{
    /**
     * Egy kiállított QR-kód ennyi percig fogadható el - a kódot
     * személyesen mutatják meg, ennél tovább nincs értelme élnie.
     */
    private const int TOKEN_TTL_MINUTES = 60;

    public function __construct(private readonly MatchesService $matchesService) {}

    /**
     * Ellenőrzi, hogy a felhasználó elérte-e már a napi limitet.
     */
    public function hasReachedDailyLimit(User $user): bool
    {
        return $this->getUsedInvitationsCount($user) >= $this->getAllowedDailyInvitations($user);
    }

    /**
     * Ellenőrzi, hogy a felhasználó elérte-e már a havi limitet.
     */
    public function hasReachedMonthlyLimit(User $user): bool
    {
        $allowed = $this->getAllowedMonthlyInvitations($user);

        return $allowed !== null && $this->getUsedMonthlyInvitationsCount($user) >= $allowed;
    }

    /**
     * Lekéri a felhasználó által az adott napon már felhasznált meghívók számát.
     */
    public function getUsedInvitationsCount(User $user): int
    {
        return (int) Cache::memo()->get($this->dailyCounterCacheKey($user), 0);
    }

    /**
     * Lekéri a felhasználó által az adott hónapban már felhasznált meghívók számát.
     */
    public function getUsedMonthlyInvitationsCount(User $user): int
    {
        return (int) Cache::memo()->get($this->monthlyCounterCacheKey($user), 0);
    }

    /**
     * Lekéri a felhasználónak még elérhető napi meghívók számát.
     *
     * A nyers napi keretet felülről a HAVI hátralévő mennyiség is korlátozza
     * - egy Free usernek pl. 1 a napi kerete, de ha a havi 5-ből már csak 0
     * maradt (mert a hónap korábbi napjain elhasználta), a "mai hátralévő"
     * szám félrevezető lenne 1-ként, hiszen a havi keret miatt ma sem tud
     * ténylegesen generálni egyet sem.
     */
    public function getRemainingInvitationsCount(User $user): int
    {
        $remaining = $this->getAllowedDailyInvitations($user) - $this->getUsedInvitationsCount($user);
        $remaining = max(0, $remaining);

        $remainingMonthly = $this->getRemainingMonthlyInvitationsCount($user);

        if ($remainingMonthly !== null) {
            $remaining = min($remaining, $remainingMonthly);
        }

        return $remaining;
    }

    /**
     * Lekéri a felhasználónak még elérhető havi meghívók számát. Null a
     * korlátlan keretet jelenti (lásd getAllowedMonthlyInvitations()).
     */
    public function getRemainingMonthlyInvitationsCount(User $user): ?int
    {
        $allowed = $this->getAllowedMonthlyInvitations($user);

        if ($allowed === null) {
            return null;
        }

        return max(0, $allowed - $this->getUsedMonthlyInvitationsCount($user));
    }

    /**
     * A QR-meghívó keret állapota a mobil API-hoz. A null limit/remaining a
     * korlátlan keretet jelenti (superadmin; a havi keretnél a Platinum is).
     * A napi "remaining" a havi hátralévő mennyiséggel is korlátozott (lásd
     * getRemainingInvitationsCount()).
     *
     * @return array{daily: array{limit: ?int, used: int, remaining: ?int}, monthly: array{limit: ?int, used: int, remaining: ?int}}
     */
    public function quotaSnapshot(User $user): array
    {
        $dailyAllowed = $this->getAllowedDailyInvitations($user);
        $dailyUnlimited = $dailyAllowed === PHP_INT_MAX;

        return [
            'daily' => [
                'limit' => $dailyUnlimited ? null : $dailyAllowed,
                'used' => $this->getUsedInvitationsCount($user),
                'remaining' => $dailyUnlimited ? null : $this->getRemainingInvitationsCount($user),
            ],
            'monthly' => [
                'limit' => $this->getAllowedMonthlyInvitations($user),
                'used' => $this->getUsedMonthlyInvitationsCount($user),
                'remaining' => $this->getRemainingMonthlyInvitationsCount($user),
            ],
        ];
    }

    /**
     * A userhez tartozó napi QR-kód keret, a subscription csomagja alapján -
     * lásd App\Enums\SubscriptionPlan::dailyQrInvitationLimit().
     */
    public function getAllowedDailyInvitations(User $user): int
    {
        if ($user->role === Role::Superadmin) {
            return PHP_INT_MAX;
        }

        return $this->getPlanForUser($user)->dailyQrInvitationLimit();
    }

    /**
     * A userhez tartozó havi QR-kód keret, a subscription csomagja alapján.
     * Null a korlátlan keretet jelenti (superadmin, vagy Platinum - lásd
     * App\Enums\SubscriptionPlan::monthlyQrInvitationLimit()).
     */
    public function getAllowedMonthlyInvitations(User $user): ?int
    {
        if ($user->role === Role::Superadmin) {
            return null;
        }

        return $this->getPlanForUser($user)->monthlyQrInvitationLimit();
    }

    /**
     * SubscriptionPlan::forUser() a user aktív Cashier subscription-jét
     * (MySQL) kérdezi le - generateForUser() egy híváson belül kétszer is
     * rákérdezne (napi + havi keret), a confirm oldal pedig ismét egyszer
     * (hasReachedDailyLimit()+hasReachedMonthlyLimit() együtt már négyszer).
     * A csomag ezért a közös csomag-cache-ből jön (SubscriptionPlan::
     * cachedForUser()): az előfizetés minden mentése törli, és
     * App\Http\Controllers\StripeWebhookController is explicit törli a
     * customer.subscription.updated/deleted eseményeken (lásd
     * forgetCachedPlan() hívásait ott).
     *
     * Cache::memo(): a confirm oldal ugyanazon a kérésen belül négyszer is
     * kéri a csomagot (napi/havi keret, hátralévő napi/havi szám) - Redisből
     * csak az első jön. A számlálók (lásd getUsed*Count()) ugyanígy; minden
     * írásuk (AtomicCounter, rollbackCounters(), forget) is a memón megy
     * át, hogy a kérés további része a friss értéket lássa.
     */
    private function getPlanForUser(User $user): SubscriptionPlan
    {
        return SubscriptionPlan::cachedForUser($user);
    }

    /**
     * A cache-elt csomag explicit törlése - lásd getPlanForUser() docblockja.
     * Hívandó minden olyan Stripe eseményen, ami megváltoztathatja a user
     * aktív "default" előfizetését (létrejötte, frissülése, megszűnése).
     */
    public function forgetCachedPlan(User $user): void
    {
        SubscriptionPlan::forgetCachedForUser($user->id);
        EventInvitePlan::forgetCachedForUser($user->id);
    }

    /**
     * Admin "cache ürítése" művelethez - a userhez ebben a service-ben
     * cache-elt ÖSSZES adat törlése. A QR-token cache (lásd
     * qrTokenCacheKey()) SZÁNDÉKOSAN nem tartozik ide: azt a token
     * azonosítja, nem a userId, ezért egy adott user aktív tokenjei nem
     * is kereshetők vissza (nincs mit a userId-ból visszafejteni).
     */
    public function forgetAllCachedDataForUser(User $user): void
    {
        $this->forgetCachedPlan($user);
        Cache::memo()->forget($this->dailyCounterCacheKey($user));
        Cache::memo()->forget($this->monthlyCounterCacheKey($user));
    }

    /**
     * QR kód generálása és cache-elése a felhasználó számára.
     *
     * A napi ÉS a havi limitet is ATOMI increment-tel érvényesítjük (lásd
     * incrementDailyCounter()/incrementMonthlyCounter()): előbb növeljük
     * mindkét számlálót, és az így kapott, garantáltan pontos értékeket
     * hasonlítjuk a limitekhez - nem pedig előbb elolvassuk
     * (hasReachedDailyLimit()/hasReachedMonthlyLimit()), majd külön
     * növeljük, mert az a két lépés között versenyhelyzetet engedne (két
     * egyidejű kérés mindkettő a limit alatti számot látná, mindkettő
     * átmenne az ellenőrzésen, és együtt túllépnék a limitet). Ha
     * bármelyik keret betelt, MINDKÉT számlálót visszavonjuk, mielőtt
     * dobunk - egy sikertelen próbálkozás sosem fogyaszt keretet (lásd
     * App\Services\EventInviteQuotaService::reserveSlotForInvite() ugyanezt a
     * mintát).
     *
     * FONTOS: a cache kulcs a TOKEN-t azonosítja, NEM a lentebbi, renderelt
     * QR-képet - korábban ez a kettő fel volt cserélve (a cache kulcs a
     * renderelt kép teljes SVG tartalmából épült), ami azt jelentette, hogy
     * egy valós telefonos szkennelés (ami a linkből a tokent kapja vissza)
     * SOHA nem talált volna egyező cache-bejegyzést - acceptQrCode() minden
     * valódi felhasználásnál "érvénytelen kód" hibát dobott volna.
     *
     * Ez a kvóta-ellenőrzés + token-kiadás (kép nélkül): a mobil API csak a
     * tokent kéri (a QR-képet az app maga rajzolja), a webes generateForUser()
     * erre épül.
     *
     * @return array{token: string, expires_at: Carbon} expires_at: meddig fogadható el a kód.
     *
     * @throws MaxQrInvitationsReachedException
     * @throws MonthlyQrInvitationLimitReachedException
     * @throws RuntimeException
     */
    public function issueTokenForUser(User $user): array
    {
        $dailyUsed = $this->incrementDailyCounter($user);
        $monthlyUsed = $this->incrementMonthlyCounter($user);

        $dailyAllowed = $this->getAllowedDailyInvitations($user);

        if ($dailyUsed > $dailyAllowed) {
            $this->rollbackCounters($user);

            throw new MaxQrInvitationsReachedException(
                __('qr.errors.daily_limit_reached', ['limit' => $dailyAllowed]),
                usedCount: $dailyUsed,
            );
        }

        $monthlyAllowed = $this->getAllowedMonthlyInvitations($user);

        if ($monthlyAllowed !== null && $monthlyUsed > $monthlyAllowed) {
            $this->rollbackCounters($user);

            throw new MonthlyQrInvitationLimitReachedException(
                __('qr.errors.monthly_limit_reached', ['limit' => $monthlyAllowed]),
                usedCount: $monthlyUsed,
            );
        }

        $token = Str::random(32);

        $expiresAt = now()->addMinutes(self::TOKEN_TTL_MINUTES);
        $isTokenCached = Cache::put($this->qrTokenCacheKey($token), $user->id, $expiresAt);

        if (! $isTokenCached) {
            Log::error('A QR-kód mentése meghiúsult a Cache-ben.', ['user_id' => $user->id]);
            throw new RuntimeException('A QR-kód mentése meghiúsult.');
        }

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * A QR-kód linkje, amit a kép kódol (és amit a mobilapp is megkap):
     * beszkennelve közvetlenül a meghívás elfogadására navigál.
     */
    public function acceptUrl(string $token): string
    {
        return route('qr.accept', ['qrCode' => $token]);
    }

    /**
     * QR kód generálása a webes megjelenítéshez: kvóta + token (lásd
     * issueTokenForUser()) és a renderelt QR-kép.
     *
     * @return array{qr_code: mixed, token: string} qr_code: a megjelenítendő
     *                                              QR-kép (lásd QrCode::generate() - jellemzően
     *                                              Illuminate\Support\HtmlString), token: a benne kódolt link
     *                                              azonosítója (teszteléshez/naplózáshoz).
     *
     * @throws MaxQrInvitationsReachedException
     * @throws MonthlyQrInvitationLimitReachedException
     * @throws RuntimeException
     */
    public function generateForUser(User $user): array
    {
        $token = $this->issueTokenForUser($user)['token'];

        // A QR-kód egy valós, megnyitható linket kódol (nem a nyers tokent
        // önmagában), hogy egy telefon kamerájával beszkennelve közvetlenül a
        // meghívás elfogadására navigáljon.
        $qrImage = QrCode::size(500)->generate($this->acceptUrl($token));

        return ['qr_code' => $qrImage, 'token' => $token];
    }

    /**
     * A kódot kiállító (meghívó) user azonosítója, a kód felhasználása
     * nélkül - az elfogadó oldal ebből mutatja meg, ki hívta meg a usert
     * (lásd QrController::show()). Null, ha a kód ismeretlen, lejárt vagy
     * már felhasználták.
     */
    public function inviterFor(string $qrCode): ?int
    {
        $inviterUserId = Cache::get($this->qrTokenCacheKey($qrCode));

        return $inviterUserId ? (int) $inviterUserId : null;
    }

    /**
     * A meghívás elfogadása: match a meghívó és az elfogadó ($accepter)
     * között (MatchesService::createMatchForUser(), tehát az elfogadó havi
     * match-keretéből fogy, és a letiltás/korlátozás ugyanúgy kizárja). A
     * Discover körzet-ellenőrzése itt szándékosan NEM fut: a QR-kódot
     * személyesen mutatják meg, a két user épp egy helyen van.
     *
     * A kód csak SIKERES match után használódik el: ha az elfogadó nem
     * matchelhet (saját kód, havi keret, korlátozás, letiltás, már
     * matchelve vannak), a domain-kivétel továbbmegy, a kód pedig a
     * meghívónál marad, odaadhatja másnak. Korábban a Cache::pull() (külön
     * GET és DEL) előbb elhasználta, és két egyszerre beolvasó user is
     * megkaphatta ugyanazt a kódot. A zár (Cache::lock(), Redisben atomi)
     * a beolvasás-match-törlés sort sorosítja: a második elfogadó a zár
     * után már nem találja a kódot.
     *
     * @return int a meghívó user azonosítója
     *
     * @throws InvalidQrCodeException ha a kód ismeretlen, lejárt vagy már felhasználták
     * @throws MatchAlreadyExistsException
     * @throws MonthlyLikeLimitReachedException
     * @throws UserBlockedException
     * @throws UserRestrictedException
     * @throws InvalidArgumentException saját kód elfogadásakor
     */
    public function acceptQrCode(User $accepter, string $qrCode): int
    {
        return Cache::lock("qr_accept:{$qrCode}", 10)->block(5, function () use ($accepter, $qrCode): int {
            $inviterUserId = $this->inviterFor($qrCode);

            if ($inviterUserId === null) {
                throw new InvalidQrCodeException(__('qr.errors.invalid_code'));
            }

            $this->matchesService->createMatchForUser($accepter, $inviterUserId);

            Cache::forget($this->qrTokenCacheKey($qrCode));

            return $inviterUserId;
        });
    }

    private function qrTokenCacheKey(string $token): string
    {
        return "qr:{$token}";
    }

    /**
     * Atomi módon növeli a napi számlálót, és visszaadja az ÚJ értéket -
     * lásd App\Support\AtomicCounter docblockja a versenyhelyzet-mentesség
     * miértjéről.
     */
    protected function incrementDailyCounter(User $user): int
    {
        return AtomicCounter::increment($this->dailyCounterCacheKey($user), now()->endOfDay());
    }

    /**
     * Atomi módon növeli a havi számlálót - lásd incrementDailyCounter().
     */
    protected function incrementMonthlyCounter(User $user): int
    {
        return AtomicCounter::increment($this->monthlyCounterCacheKey($user), now()->endOfMonth());
    }

    private function rollbackCounters(User $user): void
    {
        Cache::memo()->decrement($this->dailyCounterCacheKey($user));
        Cache::memo()->decrement($this->monthlyCounterCacheKey($user));
    }

    /**
     * A napi és a havi számláló cache-kulcsa egy közös előreolvasáshoz
     * (Cache::memo()->many(), lásd SubscriptionOverviewService::overviewFor()).
     *
     * @return list<string>
     */
    public function counterCacheKeys(User $user): array
    {
        return [$this->dailyCounterCacheKey($user), $this->monthlyCounterCacheKey($user)];
    }

    private function dailyCounterCacheKey(User $user): string
    {
        return "qr_invitations_count:{$user->id}:".now()->format('Y-m-d');
    }

    private function monthlyCounterCacheKey(User $user): string
    {
        return "qr_invitations_count:{$user->id}:".now()->format('Y-m');
    }
}
