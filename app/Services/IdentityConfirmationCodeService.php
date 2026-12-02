<?php

namespace App\Services;

use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Notifications\IdentityConfirmationCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A jelszó nélküli fiókok (social, belépő link, telefon - User::$password
 * null) újra-azonosítása az érzékeny műveletek előtt: a Laravel
 * password.confirm middleware mögötti oldalon jelszó helyett egy emailben
 * küldött, egyszer használatos kódot kér (lásd App\Http\Controllers\Auth\
 * ConfirmPasswordController). Ugyanolyan erős, mint a belépő link: aki a
 * postafiókhoz hozzáfér, az be is tud lépni.
 *
 * SZÁNDÉKOSAN külön a MfaService email-kódjától (más cache-kulcsok, más
 * próbálkozás-számláló): egy MFA-hoz kért kód ne legyen felhasználható
 * újra-azonosításra, és fordítva.
 *
 * Jelszavas usernél nem használható: ott a jelszó az erősebb faktor, egy
 * email-kód azt gyengítené.
 *
 * Audit: a kód kiküldése (identity_confirmation_code_sent), minden hibás
 * kód (identity_confirmation_failed) és a zárolás
 * (identity_confirmation_lockout) - ugyanaz a minta, mint MfaService-nél.
 */
class IdentityConfirmationCodeService
{
    use DispatchesAuthAudit;

    /**
     * Az ebben a kérésben már beolvasott vagy beírt "elküldve" időbélyegek,
     * cache-kulcsonként (null = nincs ilyen bejegyzés).
     *
     * @var array<string, ?int>
     */
    private array $sentAt = [];

    public function isAvailableFor(User $user): bool
    {
        return $user->password === null;
    }

    public function hasPendingCode(User $user): bool
    {
        return Cache::has($this->codeKey($user));
    }

    public function resendSecondsRemaining(User $user): int
    {
        // Kérésenként egy olvasás - lásd LoginLinkService::resendSecondsRemaining().
        $key = $this->sentAtKey($user);
        $sentAt = array_key_exists($key, $this->sentAt) ? $this->sentAt[$key] : ($this->sentAt[$key] = Cache::get($key));

        return $sentAt === null ? 0 : max(0, (int) config('login.confirm_code.resend_seconds') - (now()->getTimestamp() - $sentAt));
    }

    public function isLockedOut(User $user): bool
    {
        return RateLimiter::tooManyAttempts($this->attemptsKey($user), (int) config('login.confirm_code.max_attempts'));
    }

    public function lockoutSecondsRemaining(User $user): int
    {
        return RateLimiter::availableIn($this->attemptsKey($user));
    }

    /**
     * @return bool false, ha az újraküldési várakozási idő még nem telt le
     */
    public function sendCode(User $user): bool
    {
        if ($this->resendSecondsRemaining($user) > 0) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttlMinutes = (int) config('login.confirm_code.ttl_minutes');

        Cache::put($this->codeKey($user), Hash::make($code), now()->addMinutes($ttlMinutes));
        $this->sentAt[$this->sentAtKey($user)] = now()->getTimestamp();
        Cache::put($this->sentAtKey($user), $this->sentAt[$this->sentAtKey($user)], now()->addMinutes($ttlMinutes));

        $user->notify(new IdentityConfirmationCodeNotification($code, $ttlMinutes));

        $this->audit($user, 'identity_confirmation_code_sent');

        return true;
    }

    /**
     * A zárolás kijelzését a hívó intézi (isLockedOut(), lásd
     * ConfirmPasswordController::confirm()). A próbálkozás itt az ellenőrzés
     * ELŐTT számít (RateLimiter::hit = Redis INCR, atomi), és a kereten túli
     * kérés a kódot meg sem nézi - korábban csak a hibás kód UTÁN számított,
     * így a zárolás-ellenőrzés és a számlálás között (a bcrypt-ellenőrzés
     * idejére) párhuzamos kérésekkel a max_attempts-nél jóval több tipp is
     * leadható volt. Ugyanez a minta, mint PhoneCodeService-nél.
     */
    public function verifyCode(User $user, string $code): bool
    {
        $attempt = RateLimiter::hit($this->attemptsKey($user), (int) config('login.confirm_code.lockout_minutes') * 60);

        if ($attempt > (int) config('login.confirm_code.max_attempts')) {
            return false;
        }

        $hash = Cache::get($this->codeKey($user));

        if ($hash === null || ! Hash::check(preg_replace('/\s+/', '', $code), $hash)) {
            $this->recordFailure($user, $attempt);

            return false;
        }

        Cache::forget($this->codeKey($user));
        Cache::forget($this->sentAtKey($user));
        RateLimiter::clear($this->attemptsKey($user));

        return true;
    }

    private function recordFailure(User $user, int $attempt): void
    {
        $this->audit($user, 'identity_confirmation_failed');

        if ($attempt === (int) config('login.confirm_code.max_attempts')) {
            $this->audit($user, 'identity_confirmation_lockout', ['lockout_minutes' => (int) config('login.confirm_code.lockout_minutes')]);
        }
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function audit(User $user, string $event, array $newValues = []): void
    {
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: $event,
            userId: $user->id,
            ipAddress: request()->ip(),
            newValues: $newValues,
        );
    }

    private function attemptsKey(User $user): string
    {
        return 'identity_confirmation:attempts:'.$user->id;
    }

    private function codeKey(User $user): string
    {
        return 'identity_confirmation:code:'.$user->id;
    }

    private function sentAtKey(User $user): string
    {
        return 'identity_confirmation:sent_at:'.$user->id;
    }
}
