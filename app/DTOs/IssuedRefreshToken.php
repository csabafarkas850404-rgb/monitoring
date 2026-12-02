<?php

namespace App\DTOs;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Egy frissen kiadott refresh token - a nyers token CSAK itt létezik, a
 * DB-be a hash-e kerül (lásd App\Services\RefreshTokenService). A $user a
 * kiadáskor (refreshnél: a rotáció tranzakciójában) frissen olvasott user,
 * ebből készül az új access token.
 */
final class IssuedRefreshToken
{
    public function __construct(
        public readonly User $user,
        #[\SensitiveParameter] public readonly string $plainTextToken,
        public readonly string $familyId,
        public readonly CarbonInterface $expiresAt,
    ) {}
}
