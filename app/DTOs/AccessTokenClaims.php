<?php

namespace App\DTOs;

/**
 * Egy access token (JWT) ellenőrzött claimjei - lásd App\Services\
 * JwtService. A user-attribútumok (name, email, role, locale,
 * emailVerifiedAt) a kiadás pillanatát tükrözik, legfeljebb az access
 * token élettartamáig (config('auth.jwt.access_token_ttl_seconds')) lehetnek
 * elavultak; minden refresh friss DB-adatból ad ki újat.
 */
final class AccessTokenClaims
{
    public function __construct(
        public readonly int $userId,
        // jti: ez kerül kijelentkezéskor a Redis blacklistre.
        public readonly string $tokenId,
        // sid: a refresh_tokens.family_id, vagyis a bejelentkezés (eszköz).
        public readonly string $sessionId,
        public readonly int $issuedAt,
        public readonly int $expiresAt,
        public readonly string $name,
        public readonly string $email,
        public readonly int $role,
        public readonly ?string $locale,
        public readonly ?int $emailVerifiedAt,
    ) {}

    public function secondsUntilExpiry(): int
    {
        return max(0, $this->expiresAt - now()->getTimestamp());
    }
}
