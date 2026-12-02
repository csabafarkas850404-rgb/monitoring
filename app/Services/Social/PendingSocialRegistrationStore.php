<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Az új user közösségi regisztrációjának ideiglenes tárolója a mobil API-n:
 * a webes SocialLoginController a sessionben tartja (SESSION_KEY), az API
 * állapotmentes, ezért egy rövid életű, véletlen registration_token mögötti
 * cache-bejegyzés. A bejegyzés titkosított (az Apple refresh tokent is
 * tartalmazhatja), a token csak hash-elve kerül a cache-kulcsba.
 */
class PendingSocialRegistrationStore
{
    public function put(SocialIdentity $identity): string
    {
        $token = Str::random(64);

        Cache::put(
            $this->key($token),
            Crypt::encryptString((string) json_encode($identity->toArray())),
            now()->addMinutes((int) config('login.social_app.registration_ttl_minutes')),
        );

        return $token;
    }

    public function get(string $token): ?SocialIdentity
    {
        $payload = Cache::get($this->key($token));

        if (! is_string($payload)) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($data) ? SocialIdentity::fromArray($data) : null;
    }

    public function forget(string $token): void
    {
        Cache::forget($this->key($token));
    }

    private function key(string $token): string
    {
        return 'social_registration:'.hash('sha256', $token);
    }
}
