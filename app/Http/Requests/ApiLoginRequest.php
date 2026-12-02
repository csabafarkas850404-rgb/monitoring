<?php

namespace App\Http\Requests;

use App\Enums\AccessGate;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

/**
 * Az API login (App\Http\Controllers\Api\AuthController::login())
 * credential-ellenőrzése. A webes LoginController (ThrottlesLogins)
 * mintáját követi: email+IP kulcsonként MAX_ATTEMPTS hibás próbálkozás
 * után zárol, és ugyanazokat a Failed/Lockout eseményeket váltja ki, így
 * az audit listenerek (App\Listeners\LogFailedLoginAttempt, LogLoginLockout)
 * az API-s próbálkozásokat is naplózzák.
 */
class ApiLoginRequest extends FormRequest
{
    private const int MAX_ATTEMPTS = 5;

    private const int DECAY_SECONDS = 60;

    /**
     * Az e-mail-cím elleni, IP-FÜGGETLEN hibás-próbálkozás zár: az email+IP szerinti
     * zár (fent) egy elosztott, sok IP-ről jövő jelszópróbálgatást nem fog meg
     * (minden IP kap saját 5 próbát). Ez címenként összesen ennyi hibás próbát
     * enged ennyi másodpercen belül, bárhonnan. Kompromisszum: aki ismeri a
     * címet, ennyi hibás próbával ideiglenesen zárolhatja az API-s belépést (a
     * webes belépést nem); a magasabb küszöb ezt nehezíti.
     */
    private const int EMAIL_MAX_ATTEMPTS = 20;

    private const int EMAIL_DECAY_SECONDS = 900;

    /**
     * Ugyanaz, mint a SessionGuard::hasValidCredentials()-é: a válaszidő
     * ne árulja el, hogy létezik-e az email cím.
     */
    private const int MINIMUM_RESPONSE_MICROSECONDS = 200_000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Közvetlenül a user providert használjuk (nem az Auth::attempt()-et),
     * mert az a 'web' session guardba léptetne be.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => $this->string('email')->value(),
            'password' => $this->string('password')->value(),
        ];
        $provider = Auth::createUserProvider('users');

        [$user, $isValid] = app(Timebox::class)->call(function (Timebox $timebox) use ($provider, $credentials): array {
            $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);
            $isValid = $user instanceof User && $provider->validateCredentials($user, $credentials);

            if ($isValid) {
                $timebox->returnEarly();
            }

            return [$user, $isValid];
        }, self::MINIMUM_RESPONSE_MICROSECONDS);

        if (! $isValid) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            RateLimiter::hit($this->emailThrottleKey(), self::EMAIL_DECAY_SECONDS);
            event(new Failed('jwt', $user, ['email' => $credentials['email']]));

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());

        // Az aktiválás kötelező (lásd EnsureEmailIsVerified) - a jelszó helyes,
        // ezért ez az üzenet nem árul el semmit idegennek.
        if (! $user->hasVerifiedEmail()) {
            throw new HttpResponseException(response()->json([
                'message' => AccessGate::EmailNotVerified->message(),
                'error' => AccessGate::EmailNotVerified->value,
            ], 403));
        }

        /** @var User $user */
        return $user;
    }

    /**
     * @throws HttpResponseException
     */
    private function ensureIsNotRateLimited(): void
    {
        $lockedKey = match (true) {
            RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS) => $this->throttleKey(),
            RateLimiter::tooManyAttempts($this->emailThrottleKey(), self::EMAIL_MAX_ATTEMPTS) => $this->emailThrottleKey(),
            default => null,
        };

        if ($lockedKey === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($lockedKey);

        throw new HttpResponseException(response()->json([
            'message' => __('auth.throttle', ['seconds' => $seconds]),
            'error' => 'too_many_requests',
        ], 429, ['Retry-After' => $seconds]));
    }

    private function emailThrottleKey(): string
    {
        return 'api_login_email:'.Str::transliterate(Str::lower($this->string('email')->value()));
    }

    private function throttleKey(): string
    {
        return 'api_login:'.Str::transliterate(Str::lower($this->string('email')->value()).'|'.$this->ip());
    }
}
