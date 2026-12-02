<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A kényes műveletek előtti újra-azonosítás tokenje a mobil API-n - a webes
 * password.confirm megfelelője. A webes megerősítés a sessionben él
 * (auth.password_confirmed_at); az API állapotmentes, ezért a sikeres
 * megerősítés (jelszó vagy e-mailes kód, lásd App\Http\Controllers\Api\
 * ConfirmationController) egy rövid életű confirmation_token-t ad, amit az app
 * a kényes végpontokon az X-Confirmation-Token fejlécben küld (lásd
 * App\Http\Middleware\RequireApiConfirmation).
 *
 * A token a userhez ÉS a JWT sid-jéhez (a bejelentkezéshez/eszközhöz) kötött:
 * egy másik eszköz vagy másik user tokenje nem jó, kijelentkezés után pedig a
 * sid megszűnik. A cache-ben csak a token hash-e él.
 */
class ApiConfirmationService
{
    /**
     * @return array{token: string, expires_in: int}
     */
    public function issue(User $user, string $sessionId): array
    {
        $token = Str::random(64);
        $ttl = $this->ttlSeconds();

        Cache::put($this->key($token), ['user_id' => $user->id, 'sid' => $sessionId], $ttl);

        return ['token' => $token, 'expires_in' => $ttl];
    }

    public function isValid(?string $token, int $userId, string $sessionId): bool
    {
        if ($token === null || strlen($token) !== 64) {
            return false;
        }

        $entry = Cache::get($this->key($token));

        return is_array($entry) && $entry['user_id'] === $userId && hash_equals((string) $entry['sid'], $sessionId);
    }

    public function forget(string $token): void
    {
        Cache::forget($this->key($token));
    }

    private function ttlSeconds(): int
    {
        return (int) config('auth.jwt.confirmation_ttl_seconds', 600);
    }

    private function key(string $token): string
    {
        return 'api_confirmation:'.hash('sha256', $token);
    }
}
