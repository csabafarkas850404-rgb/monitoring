<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use App\Exceptions\SocialLoginException;
use App\Support\LoginMethods;

/**
 * A natív Google-belépés ID tokenjének ellenőrzése (POST /api/v1/auth/
 * social/google). A célközönség a configban felsorolt iOS-, Android- és web
 * OAuth kliens-azonosítók egyike (lásd LoginMethods::googleAudiences()).
 */
class GoogleIdTokenVerifier
{
    private const string JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    public function __construct(private readonly OidcIdTokenVerifier $oidc) {}

    /**
     * @throws SocialLoginException
     */
    public function identityFor(string $idToken): SocialIdentity
    {
        $claims = $this->oidc->verify(
            $idToken,
            self::JWKS_URL,
            ['https://accounts.google.com', 'accounts.google.com'],
            LoginMethods::googleAudiences(),
        );

        $email = isset($claims['email']) && is_string($claims['email']) && $claims['email'] !== '' ? $claims['email'] : null;

        return new SocialIdentity(
            provider: 'google',
            id: $claims['sub'],
            email: $email,
            // A webes belépéssel azonos: a Google az email_verified claim-mel igazolja a címet.
            emailVerified: $email !== null && filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            // A webes belépéshez hasonlóan névre nincs szükségünk: a usernek úgyis
            // a regisztráció befejezésekor kell megadnia (adatminimalizálás).
        );
    }
}
