<?php

namespace App\Services;

use App\DTOs\PhoneChallenge;
use App\Enums\PhoneCodePurpose;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * A mobil API SMS-kódos műveleteinek (belépés, a fiókhoz adás) szerveroldali
 * állapota: a webes flow a számot a sessionben tartja
 * (PhoneLoginController::SESSION_PHONE_KEY), az API állapotmentes, ezért egy
 * véletlen challenge_id mögötti cache-bejegyzés. A challenge_id egyben a
 * PhoneCodeService kötése is (a weben a session): csak az a kliens küldhet
 * újra vagy ellenőrizhet kódot, amelyik a challenge_id-t kapta.
 *
 * A bejegyzés titkosított (telefonszám = személyes adat), az azonosító csak
 * hash-elve kerül a cache-kulcsba. Élettartama a kód élettartama; az
 * újraküldés meghosszabbítja (touch()).
 */
class PhoneChallengeStore
{
    public const int ID_LENGTH = 40;

    public function create(string $phoneNumber, PhoneCodePurpose $purpose, ?int $userId = null): string
    {
        $challengeId = $this->newId();

        $this->put($challengeId, new PhoneChallenge($phoneNumber, $purpose, $userId));

        return $challengeId;
    }

    /**
     * Új, még nem tárolt azonosító: a küldés előtt kell (a kód ehhez kötődik),
     * tárolni csak a sikeres küldés után érdemes (create() helyett put()).
     */
    public function newId(): string
    {
        return Str::random(self::ID_LENGTH);
    }

    public function put(string $challengeId, PhoneChallenge $challenge): void
    {
        Cache::put(
            $this->key($challengeId),
            Crypt::encryptString((string) json_encode([
                'phone' => $challenge->phoneNumber,
                'purpose' => $challenge->purpose->value,
                'user_id' => $challenge->userId,
            ])),
            now()->addMinutes((int) config('login.sms.ttl_minutes')),
        );
    }

    /**
     * A challenge, ha létezik, az adott célra szól, és (userhez kötött
     * challenge-nél) az adott useré. Bármelyik eltérésnél null, így egy másik
     * művelet vagy másik user challenge_id-je sem használható fel.
     */
    public function find(string $challengeId, PhoneCodePurpose $purpose, ?int $userId = null): ?PhoneChallenge
    {
        $payload = Cache::get($this->key($challengeId));

        if (! is_string($payload)) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data) || ($data['purpose'] ?? null) !== $purpose->value || ($data['user_id'] ?? null) !== $userId) {
            return null;
        }

        return new PhoneChallenge($data['phone'], $purpose, $data['user_id']);
    }

    public function forget(string $challengeId): void
    {
        Cache::forget($this->key($challengeId));
    }

    private function key(string $challengeId): string
    {
        return 'phone_challenge:'.hash('sha256', $challengeId);
    }
}
