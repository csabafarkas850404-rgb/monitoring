<?php

namespace App\DTOs;

use App\Enums\PhoneCodePurpose;

/**
 * Egy SMS-kódos művelet (belépés vagy a fiókhoz adás) szerveroldali állapota a
 * mobil API-n: melyik számra ment a kód - lásd App\Services\PhoneChallengeStore.
 */
final readonly class PhoneChallenge
{
    /**
     * @param  string  $phoneNumber  E.164 formátum
     * @param  int|null  $userId  a fiókhoz adásnál a kérő user (a belépésnél null)
     */
    public function __construct(
        public string $phoneNumber,
        public PhoneCodePurpose $purpose,
        public ?int $userId = null,
    ) {}
}
