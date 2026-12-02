<?php

namespace App\DTOs;

final class IssuedAccessToken
{
    public function __construct(
        public readonly string $token,
        public readonly AccessTokenClaims $claims,
    ) {}
}
