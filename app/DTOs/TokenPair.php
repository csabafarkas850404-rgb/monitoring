<?php

namespace App\DTOs;

/**
 * A login és a refresh válasza - lásd App\Http\Resources\TokenPairResource.
 */
final class TokenPair
{
    public function __construct(
        public readonly IssuedAccessToken $accessToken,
        public readonly IssuedRefreshToken $refreshToken,
    ) {}
}
