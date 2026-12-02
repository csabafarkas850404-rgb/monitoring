<?php

namespace App\Services;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Support\AuditContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Egyszer használatos belépési link emailben - lásd config/login.php
 * 'email_link', App\Http\Controllers\Auth\LoginLinkController.
 *
 * A link egy 64 karakteres véletlen tokent hordoz (az email címet nem); a
 * cache-ben (Redis) csak a token SHA-256 hash-e él 'ttl_minutes'-ig, a
 * user ID-jával. Nincs hozzá DB-tábla. Egy új link kérése a user előző,
 * még fel nem használt linkjét érvényteleníti.
 *
 * Nem létező email címre nem küldünk semmit, de a hívó (controller) ezt
 * NEM árulja el - a válasz mindkét esetben ugyanaz.
 */
class LoginLinkService
{
    use DispatchesAuthAudit;

    /**
     * Az ebben a kérésben már beolvasott vagy beírt "elküldve" időbélyegek,
     * cache-kulcsonként (null = nincs ilyen bejegyzés).
     *
     * @var array<string, ?int>
     */
    private array $sentAt = [];

    public function __construct(private readonly AuditContext $auditContext) {}

    /**
     * A $knownUser a hívó által már betöltött, ehhez a címhez tartozó user -
     * megadva a cím szerinti keresés elmarad.
     *
     * @return bool false, ha az újraküldési várakozási idő még nem telt le
     */
    public function sendLink(string $email, ?User $knownUser = null): bool
    {
        if ($this->resendSecondsRemaining($email) > 0) {
            return false;
        }

        $ttlMinutes = (int) config('login.email_link.ttl_minutes');
        $this->sentAt[$this->sentAtKey($email)] = now()->getTimestamp();
        Cache::put($this->sentAtKey($email), $this->sentAt[$this->sentAtKey($email)], now()->addMinutes($ttlMinutes));

        $user = $knownUser ?? User::where('email', $this->normalize($email))->first();

        if ($user === null) {
            return true;
        }

        if ($previousTokenHash = Cache::get($this->userTokenKey($user->id))) {
            Cache::forget('login_link:'.$previousTokenHash);
        }

        $token = Str::random(64);
        $tokenHash = hash('sha256', $token);

        Cache::put('login_link:'.$tokenHash, $user->id, now()->addMinutes($ttlMinutes));
        Cache::put($this->userTokenKey($user->id), $tokenHash, now()->addMinutes($ttlMinutes));

        $user->notify(new LoginLinkNotification(route('login.link.confirm', ['token' => $token]), $ttlMinutes));

        // Aktor nincs (vendég kérte, nem feltétlenül a user maga) - a
        // bejegyzés a user audit-előzményébe kerül.
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'login_link_sent',
            userId: null,
            ipAddress: $this->auditContext->ipAddress(),
        );

        return true;
    }

    public function resendSecondsRemaining(string $email): int
    {
        // Kérésenként egy olvasás: a küldés előtti ellenőrzés, majd a válasz
        // "ennyi másodperc múlva kérhető újra" értéke ugyanabból dolgozik.
        $key = $this->sentAtKey($email);
        $sentAt = array_key_exists($key, $this->sentAt) ? $this->sentAt[$key] : ($this->sentAt[$key] = Cache::get($key));

        return $sentAt === null ? 0 : max(0, (int) config('login.email_link.resend_seconds') - (now()->getTimestamp() - $sentAt));
    }

    /**
     * A tokenhez tartozó user, a token felhasználása NÉLKÜL (a megerősítő
     * oldalhoz).
     */
    public function findUser(string $token): ?User
    {
        $userId = Cache::get('login_link:'.hash('sha256', $token));

        return $userId === null ? null : User::find($userId);
    }

    /**
     * Felhasználja (törli) a tokent, és visszaadja a hozzá tartozó usert.
     *
     * A Cache::pull() külön GET és DEL - két párhuzamos kérés ugyanazzal a
     * linkkel mindkettő megkapná a usert. Ezért csak az a kérés lép be,
     * amelyiknek a törlése ténylegesen törölt (Redis DEL = 1).
     */
    public function consume(string $token): ?User
    {
        $key = 'login_link:'.hash('sha256', $token);
        $userId = Cache::get($key);

        if ($userId === null || ! Cache::forget($key)) {
            // Lejárt, már felhasznált vagy nem létező token - ismétlődve
            // token-találgatásra utalhat. A tokenhez nem tudunk usert kötni,
            // ezért logikai "AuthEvent" alatt kerül a naplóba.
            $this->dispatchAuthAudit(
                auditableType: 'AuthEvent',
                auditableId: 'login_link',
                event: 'login_link_invalid',
                userId: null,
                ipAddress: $this->auditContext->ipAddress(),
            );

            return null;
        }

        Cache::forget($this->userTokenKey($userId));

        return User::find($userId);
    }

    /**
     * A user függő belépő linkjének érvénytelenítése (pl. e-mail-cím cseréjekor: a
     * régi címre küldött link az új címhez tartozó fiókba már ne léptessen be).
     */
    public function invalidateFor(User $user): void
    {
        if ($tokenHash = Cache::get($this->userTokenKey($user->id))) {
            Cache::forget('login_link:'.$tokenHash);
        }

        Cache::forget($this->userTokenKey($user->id));
    }

    private function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function userTokenKey(int $userId): string
    {
        return 'login_link_user:'.$userId;
    }

    /**
     * Az email cím csak HMAC-elve (APP_KEY) kerül a cache-kulcsba - Redis-ben
     * ne legyen olvasható személyes adat, és egy email-listával se lehessen
     * visszakeresni.
     */
    private function sentAtKey(string $email): string
    {
        return 'login_link_sent_at:'.hash_hmac('sha256', $this->normalize($email), (string) config('app.key'));
    }
}
