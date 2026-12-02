<?php

namespace App\Services;

use App\Enums\Role;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Notifications\MfaEmailCodeNotification;
use App\Support\Totp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Az admin userek (role != Regular) kétlépcsős azonosítása - lásd
 * config/mfa.php, App\Http\Middleware\EnsureMfaVerified és
 * App\Http\Controllers\Auth\MfaController.
 *
 * Az igazolt állapot a sessionben él (SESSION_KEY = a user ID-ja), tehát
 * minden új belépés (jelszó, social login, "emlékezz rám" cookie) újra
 * második faktort kér. A hibás kódok száma (email és TOTP együtt)
 * RateLimiterrel korlátozott: 'max_attempts' hiba után 'lockout_minutes'-ig
 * zárolva.
 *
 * Audit: az email-kód kiküldése (mfa_email_code_sent), minden hibás kód
 * (mfa_failed), a zárolás (mfa_lockout) és a sikeres igazolás
 * (mfa_verified) a user audit-előzményébe kerül - a TOTP be- és
 * kikapcsolása a User modell mfa_* mezőinek változásaként (HasQueuedAudits).
 */
class MfaService
{
    use DispatchesAuthAudit;

    public const string SESSION_KEY = 'mfa_verified_user_id';

    public const string PENDING_TOTP_SECRET_KEY = 'mfa_pending_totp_secret';

    public function isRequiredFor(User $user): bool
    {
        return (bool) config('mfa.enabled')
            && $user->role !== Role::Regular
            && $this->allowedMethods() !== [];
    }

    /**
     * @return list<'email'|'totp'>
     */
    public function allowedMethods(): array
    {
        return config('mfa.methods', []);
    }

    public function isMethodAllowed(string $method): bool
    {
        return in_array($method, $this->allowedMethods(), true);
    }

    public function hasTotp(User $user): bool
    {
        return $user->mfa_totp_confirmed_at !== null && filled($user->mfa_totp_secret);
    }

    /**
     * Csak TOTP engedélyezett, de a user még nem állította be - ilyenkor a
     * beállítás maga a belépés második lépése (nincs mivel előbb igazolni).
     */
    public function mustEnrollTotp(User $user): bool
    {
        return ! $this->isMethodAllowed('email') && $this->isMethodAllowed('totp') && ! $this->hasTotp($user);
    }

    public function isVerified(User $user): bool
    {
        return session(self::SESSION_KEY) === $user->id;
    }

    /**
     * @param  'email'|'totp'  $method
     */
    public function markVerified(User $user, string $method): void
    {
        session()->regenerate();
        session()->put(self::SESSION_KEY, $user->id);
        RateLimiter::clear($this->attemptsKey($user));

        $this->audit($user, 'mfa_verified', ['method' => $method]);
    }

    public function isLockedOut(User $user): bool
    {
        return RateLimiter::tooManyAttempts($this->attemptsKey($user), (int) config('mfa.max_attempts'));
    }

    public function lockoutSecondsRemaining(User $user): int
    {
        return RateLimiter::availableIn($this->attemptsKey($user));
    }

    public function emailResendSecondsRemaining(User $user): int
    {
        $sentAt = Cache::get($this->emailSentKey($user));

        return $sentAt === null ? 0 : max(0, (int) config('mfa.email_resend_seconds') - (now()->getTimestamp() - $sentAt));
    }

    /**
     * @return bool false, ha az újraküldési várakozási idő még nem telt le
     */
    public function sendEmailCode(User $user): bool
    {
        if ($this->emailResendSecondsRemaining($user) > 0) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttlMinutes = (int) config('mfa.email_code_ttl_minutes');

        Cache::put($this->emailCodeKey($user), Hash::make($code), now()->addMinutes($ttlMinutes));
        Cache::put($this->emailSentKey($user), now()->getTimestamp(), now()->addMinutes($ttlMinutes));

        $user->notify(new MfaEmailCodeNotification($code, $ttlMinutes));

        $this->audit($user, 'mfa_email_code_sent');

        return true;
    }

    public function verifyEmailCode(User $user, string $code): bool
    {
        $attempt = $this->reserveAttempt($user);

        if ($attempt > (int) config('mfa.max_attempts')) {
            return false;
        }

        $hash = Cache::get($this->emailCodeKey($user));

        if ($hash === null || ! Hash::check(preg_replace('/\s+/', '', $code), $hash)) {
            $this->recordFailure($user, 'email', $attempt);

            return false;
        }

        Cache::forget($this->emailCodeKey($user));
        Cache::forget($this->emailSentKey($user));

        return true;
    }

    public function verifyTotp(User $user, string $code): bool
    {
        if (! $this->hasTotp($user)) {
            return false;
        }

        return $this->verifyTotpAgainstSecret($user, $user->mfa_totp_secret, $code);
    }

    /**
     * Új TOTP titkos kulcs a beállításhoz - a sessionben tároljuk a
     * megerősítésig, így egy félbehagyott beállítás nem írja felül a
     * meglévő (működő) kulcsot.
     */
    public function pendingTotpSecret(): string
    {
        if (! session()->has(self::PENDING_TOTP_SECRET_KEY)) {
            session()->put(self::PENDING_TOTP_SECRET_KEY, Totp::generateSecret());
        }

        return session(self::PENDING_TOTP_SECRET_KEY);
    }

    public function totpProvisioningUri(User $user, string $secret): string
    {
        return Totp::provisioningUri($secret, $user->email, (string) config('mfa.totp_issuer'));
    }

    public function confirmTotp(User $user, string $code): bool
    {
        $secret = session(self::PENDING_TOTP_SECRET_KEY);

        if ($secret === null || ! $this->verifyTotpAgainstSecret($user, $secret, $code)) {
            return false;
        }

        $user->forceFill([
            'mfa_totp_secret' => $secret,
            'mfa_totp_confirmed_at' => now(),
        ])->save();

        session()->forget(self::PENDING_TOTP_SECRET_KEY);

        return true;
    }

    public function disableTotp(User $user): void
    {
        $user->forceFill([
            'mfa_totp_secret' => null,
            'mfa_totp_confirmed_at' => null,
        ])->save();
    }

    private function verifyTotpAgainstSecret(User $user, string $secret, string $code): bool
    {
        $attempt = $this->reserveAttempt($user);

        if ($attempt > (int) config('mfa.max_attempts')) {
            return false;
        }

        $timestep = Totp::verify($secret, $code);

        // Replay-védelem: egy már elfogadott (vagy korábbi) lépés kódja
        // nem használható újra az érvényességi ablakon belül sem.
        $lastUsedKey = 'mfa:totp_last_step:'.$user->id;
        if ($timestep === null || $timestep <= (int) Cache::get($lastUsedKey, -1)) {
            $this->recordFailure($user, 'totp', $attempt);

            return false;
        }

        Cache::put($lastUsedKey, $timestep, now()->addMinutes(5));

        return true;
    }

    /**
     * @param  'email'|'totp'  $method
     */
    /**
     * A próbálkozás az ellenőrzés ELŐTT számít (RateLimiter::hit = Redis INCR,
     * atomi), és a kereten túli kérés a kódot meg sem nézi - korábban csak a
     * hibás kód UTÁN számított, így a zárolás-ellenőrzés (MfaController) és a
     * számlálás között párhuzamos kérésekkel több tipp is leadható volt. A
     * sikeres belépés (markVerified()) nullázza.
     */
    private function reserveAttempt(User $user): int
    {
        return RateLimiter::hit($this->attemptsKey($user), (int) config('mfa.lockout_minutes') * 60);
    }

    private function recordFailure(User $user, string $method, int $attempt): void
    {
        $this->audit($user, 'mfa_failed', ['method' => $method]);

        if ($attempt === (int) config('mfa.max_attempts')) {
            $this->audit($user, 'mfa_lockout', ['lockout_minutes' => (int) config('mfa.lockout_minutes')]);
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
        return 'mfa:attempts:'.$user->id;
    }

    private function emailCodeKey(User $user): string
    {
        return 'mfa:email_code:'.$user->id;
    }

    private function emailSentKey(User $user): string
    {
        return 'mfa:email_sent_at:'.$user->id;
    }
}
