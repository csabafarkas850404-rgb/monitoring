<?php

namespace Tests\Concerns;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

/**
 * Hamis Google/Apple OpenID Connect kiadó a közösségi belépés tesztjeihez:
 * egy teszt-RSA kulcspár, a JWKS-végpontok HTTP-hamisítása és aláírt ID tokenek.
 */
trait FakesOidcProviders
{
    protected const string GOOGLE_JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    protected const string APPLE_JWKS_URL = 'https://appleid.apple.com/auth/keys';

    protected const string OIDC_KID = 'test-key-1';

    /**
     * @var array{private: string, jwk: array<string, string>}|null
     */
    private static ?array $oidcKeyPair = null;

    /**
     * @return array{private: string, jwk: array<string, string>}
     */
    private static function oidcKeyPair(): array
    {
        if (self::$oidcKeyPair !== null) {
            return self::$oidcKeyPair;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem);
        $rsa = openssl_pkey_get_details($key)['rsa'];

        return self::$oidcKeyPair = [
            'private' => $privatePem,
            'jwk' => [
                'kty' => 'RSA',
                'kid' => self::OIDC_KID,
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => JWT::urlsafeB64Encode($rsa['n']),
                'e' => JWT::urlsafeB64Encode($rsa['e']),
            ],
        ];
    }

    /**
     * A JWKS-végpontok hamisítása; a további hamis válaszok ($extra) ugyanabba a
     * Http::fake()-be kerülnek (a Laravel az első egyező mintát használja).
     *
     * @param  array<string, mixed>  $extra
     */
    protected function fakeOidcJwks(array $extra = []): void
    {
        $jwks = ['keys' => [self::oidcKeyPair()['jwk']]];

        Http::fake([
            self::GOOGLE_JWKS_URL => Http::response($jwks),
            self::APPLE_JWKS_URL => Http::response($jwks),
            ...$extra,
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    protected function signOidcToken(array $claims, ?string $kid = null, ?string $privateKey = null): string
    {
        return JWT::encode(
            $claims,
            $privateKey ?? self::oidcKeyPair()['private'],
            'RS256',
            $kid ?? self::OIDC_KID,
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function googleIdToken(array $overrides = []): string
    {
        return $this->signOidcToken(array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-google-ios-client',
            'sub' => 'google-sub-1',
            'email' => 'google.user@example.com',
            'email_verified' => true,
            'name' => 'Google User',
            'iat' => now()->getTimestamp(),
            'exp' => now()->addHour()->getTimestamp(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function appleIdToken(array $overrides = []): string
    {
        return $this->signOidcToken(array_merge([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'hu.booker.app',
            'sub' => 'apple-sub-1',
            'email' => 'apple.user@example.com',
            'email_verified' => 'true',
            'is_private_email' => 'false',
            'nonce' => hash('sha256', 'raw-nonce-123'),
            'iat' => now()->getTimestamp(),
            'exp' => now()->addMinutes(10)->getTimestamp(),
        ], $overrides));
    }
}
