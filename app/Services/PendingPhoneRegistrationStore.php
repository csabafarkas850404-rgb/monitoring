<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Az új user telefonos regisztrációjának ideiglenes tárolója a mobil API-n:
 * a webes PhoneLoginController a sessionben tartja
 * (SESSION_PENDING_KEY), az API állapotmentes, ezért egy rövid életű, véletlen
 * registration_token mögötti cache-bejegyzés. Az igazolt szám a DB-be csak a
 * regisztráció befejezésekor kerül. A bejegyzés titkosított, a token csak
 * hash-elve kerül a cache-kulcsba.
 */
class PendingPhoneRegistrationStore
{
    public const int TOKEN_LENGTH = 64;

    /**
     * @param  string  $phoneNumber  az SMS-kóddal igazolt szám, E.164 formátum
     */
    public function put(string $phoneNumber): string
    {
        $token = Str::random(self::TOKEN_LENGTH);

        Cache::put(
            $this->key($token),
            Crypt::encryptString($phoneNumber),
            now()->addMinutes((int) config('login.sms.registration_ttl_minutes')),
        );

        return $token;
    }

    public function get(string $token): ?string
    {
        $payload = Cache::get($this->key($token));

        if (! is_string($payload)) {
            return null;
        }

        try {
            return Crypt::decryptString($payload);
        } catch (Throwable) {
            return null;
        }
    }

    public function forget(string $token): void
    {
        Cache::forget($this->key($token));
    }

    private function key(string $token): string
    {
        return 'phone_registration:'.hash('sha256', $token);
    }
}
