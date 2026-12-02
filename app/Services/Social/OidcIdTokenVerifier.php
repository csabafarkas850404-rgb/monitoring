<?php

namespace App\Services\Social;

use App\Exceptions\SocialLoginException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Egy OpenID Connect ID token (Google, Apple) ellenőrzése a kiadó nyilvános
 * kulcskészletével (JWKS): aláírás, lejárat, kiadó (iss) és célközönség (aud).
 *
 * A JWKS cache-elt (config('login.social_app.jwks_ttl_minutes')): a kulcsok
 * ritkán cserélődnek, és minden belépésnél lekérni őket külső hívás lenne.
 * Ismeretlen kid-nél (kulcscsere) a cache-t eldobjuk és egyszer újra lekérjük.
 */
class OidcIdTokenVerifier
{
    /**
     * Az óra-eltérés tűrése másodpercben (exp / nbf / iat ellenőrzésnél).
     */
    private const int LEEWAY_SECONDS = 30;

    /**
     * @param  list<string>  $issuers  elfogadott iss értékek
     * @param  list<string>  $audiences  elfogadott aud értékek (a token aud-ja ezek egyike)
     * @return array<string, mixed> a token claim-jei
     *
     * @throws SocialLoginException invalidToken: hibás token; providerUnavailable: a JWKS nem kérhető le
     */
    public function verify(string $token, string $jwksUrl, array $issuers, array $audiences): array
    {
        $claims = $this->decode($token, $jwksUrl);

        if (! in_array($claims['iss'] ?? null, $issuers, true)) {
            throw SocialLoginException::invalidToken();
        }

        $tokenAudiences = (array) ($claims['aud'] ?? []);
        if ($audiences === [] || array_intersect($tokenAudiences, $audiences) === []) {
            throw SocialLoginException::invalidToken();
        }

        if (! isset($claims['sub']) || ! is_string($claims['sub']) || $claims['sub'] === '') {
            throw SocialLoginException::invalidToken();
        }

        return $claims;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $token, string $jwksUrl): array
    {
        $kid = $this->keyIdOf($token);

        $keys = $this->keySet($jwksUrl, refresh: false);
        if (! isset($keys[$kid])) {
            // Kulcscsere: lehet, hogy az új kulcs még nincs a cache-ben.
            $keys = $this->keySet($jwksUrl, refresh: true);
        }

        if (! isset($keys[$kid])) {
            throw SocialLoginException::invalidToken();
        }

        // Az app órájához (now()) igazítjuk a könyvtár idejét, lásd JwtService.
        $previousTimestamp = JWT::$timestamp;
        $previousLeeway = JWT::$leeway;
        JWT::$timestamp = now()->getTimestamp();
        JWT::$leeway = self::LEEWAY_SECONDS;

        try {
            return (array) JWT::decode($token, [$kid => $keys[$kid]]);
        } catch (Throwable $e) {
            throw SocialLoginException::invalidToken($e);
        } finally {
            JWT::$timestamp = $previousTimestamp;
            JWT::$leeway = $previousLeeway;
        }
    }

    private function keyIdOf(string $token): string
    {
        $segments = explode('.', $token);

        if (count($segments) !== 3) {
            throw SocialLoginException::invalidToken();
        }

        try {
            $header = (array) JWT::jsonDecode(JWT::urlsafeB64Decode($segments[0]));
        } catch (Throwable $e) {
            throw SocialLoginException::invalidToken($e);
        }

        if (! isset($header['kid']) || ! is_string($header['kid'])) {
            throw SocialLoginException::invalidToken();
        }

        return $header['kid'];
    }

    /**
     * @return array<string, Key>
     */
    private function keySet(string $jwksUrl, bool $refresh): array
    {
        $cacheKey = 'social_jwks:'.sha1($jwksUrl);

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $jwks = Cache::remember($cacheKey, now()->addMinutes((int) config('login.social_app.jwks_ttl_minutes')), fn (): array => $this->fetch($jwksUrl));

        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $e) {
            Cache::forget($cacheKey);

            throw SocialLoginException::providerUnavailable($e);
        }
    }

    /**
     * @return array{keys: list<array<string, mixed>>}
     */
    private function fetch(string $jwksUrl): array
    {
        try {
            $response = Http::timeout(5)->connectTimeout(3)->acceptJson()->get($jwksUrl);
        } catch (ConnectionException $e) {
            throw SocialLoginException::providerUnavailable($e);
        }

        $keys = $response->successful() ? $response->json('keys') : null;

        if (! is_array($keys) || $keys === []) {
            throw SocialLoginException::providerUnavailable();
        }

        return ['keys' => $keys];
    }
}
