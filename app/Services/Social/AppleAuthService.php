<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use App\Exceptions\AppleTokenRevocationException;
use App\Exceptions\SocialLoginException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\LoginMethods;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sign in with Apple, mobil oldal: az identity token ellenőrzése (JWKS, aud =
 * Bundle ID, nonce), az authorization_code beváltása (az Apple refresh
 * tokenért) és a refresh token visszavonása.
 *
 * Az Apple refresh tokenjét tárolni kell (SocialAccount::refresh_token,
 * titkosítva): az Apple-irányelv szerint a fiók megszüntetésekor vissza kell
 * vonni (lásd revokeRefreshToken()).
 */
class AppleAuthService
{
    private const string JWKS_URL = 'https://appleid.apple.com/auth/keys';

    private const string TOKEN_URL = 'https://appleid.apple.com/auth/token';

    private const string REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    public function __construct(
        private readonly OidcIdTokenVerifier $oidc,
        private readonly AppleClientSecret $clientSecret,
    ) {}

    /**
     * @param  string  $nonce  a kliens által generált nyers nonce; az Apple a tokenben vagy a nyers értéket, vagy annak SHA-256 hexét adja vissza (az iOS SDK hash-elve kéri)
     * @param  string|null  $name  a kliens által küldött név (az Apple csak az első belépéskor adja, és csak a kliensnek)
     *
     * @throws SocialLoginException
     */
    public function identityFor(string $identityToken, string $nonce, string $authorizationCode, ?string $name = null): SocialIdentity
    {
        $claims = $this->oidc->verify($identityToken, self::JWKS_URL, [AppleClientSecret::AUDIENCE], LoginMethods::appleBundleIds());

        $this->assertNonceMatches($claims, $nonce);
        $this->assertNonceNotReplayed($claims);

        // Beváltás: az Apple refresh tokenjéért. A kód csak 1x használható, és
        // az identity tokennel ugyanahhoz a userhez kell tartoznia.
        $clientId = $this->clientIdOf($claims);
        $exchanged = $this->exchangeAuthorizationCode($authorizationCode, $clientId);

        $exchangedClaims = $this->oidc->verify($exchanged['id_token'], self::JWKS_URL, [AppleClientSecret::AUDIENCE], [$clientId]);
        if (! hash_equals($claims['sub'], $exchangedClaims['sub'])) {
            throw SocialLoginException::invalidToken();
        }

        $email = isset($claims['email']) && is_string($claims['email']) && $claims['email'] !== '' ? $claims['email'] : null;

        return new SocialIdentity(
            provider: 'apple',
            id: $claims['sub'],
            email: $email,
            // Az Apple "true" szövegként vagy logikai értékként adja; a privát
            // relay cím is érvényes, igazolt cím.
            emailVerified: $email !== null && filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            name: filled($name) ? $name : null,
            refreshToken: $exchanged['refresh_token'],
            refreshTokenClientId: $clientId,
        );
    }

    /**
     * Az Apple refresh token visszavonása (fiókmegszüntetéskor). Az Apple-nek
     * a tokent ugyanazzal a kliens-azonosítóval kell visszavonni, amelyiknek
     * kiadták.
     *
     * Az Apple által már érvénytelennek jelölt tokent (invalid_grant: a user
     * az Apple-fiókjában maga vonta vissza, vagy lejárt) nem kell visszavonni,
     * az nem hiba - különben az ilyen user sosem törölhetné a fiókját.
     *
     * @throws AppleTokenRevocationException ha az Apple elutasítja vagy nem érhető el
     */
    public function revokeRefreshToken(string $refreshToken, string $clientId): void
    {
        try {
            $response = Http::asForm()->timeout(10)->connectTimeout(3)->post(self::REVOKE_URL, [
                'client_id' => $clientId,
                'client_secret' => $this->clientSecret->forClient($clientId),
                'token' => $refreshToken,
                'token_type_hint' => 'refresh_token',
            ]);
        } catch (ConnectionException $e) {
            throw new AppleTokenRevocationException('Az Apple nem érhető el a refresh token visszavonásakor.', 0, $e);
        }

        if ($response->status() === 400 && $response->json('error') === 'invalid_grant') {
            return;
        }

        if (! $response->successful()) {
            throw new AppleTokenRevocationException('Az Apple refresh token visszavonása sikertelen (HTTP '.$response->status().').');
        }
    }

    /**
     * A user összes tárolt Apple refresh tokenjének visszavonása - a
     * fióktörlés hívja (App Store 5.1.1(v)).
     *
     * @throws AppleTokenRevocationException
     */
    public function revokeAllFor(User $user): void
    {
        $user->socialAccounts()
            ->where('provider', 'apple')
            ->whereNotNull('refresh_token')
            ->get()
            ->each(fn (SocialAccount $account) => $this->revokeRefreshToken($account->refresh_token, $account->refresh_token_client_id ?? ''));
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws SocialLoginException
     */
    private function assertNonceMatches(array $claims, string $nonce): void
    {
        $tokenNonce = $claims['nonce'] ?? null;

        if (! is_string($tokenNonce) || $nonce === '') {
            throw SocialLoginException::invalidToken();
        }

        if (! hash_equals($tokenNonce, $nonce) && ! hash_equals($tokenNonce, hash('sha256', $nonce))) {
            throw SocialLoginException::invalidToken();
        }
    }

    /**
     * Ugyanaz az identity token (és nonce) egyszer használható: a lejáratáig
     * megjegyezzük, így egy elcsípett tokent nem lehet újra beküldeni.
     *
     * @param  array<string, mixed>  $claims
     *
     * @throws SocialLoginException
     */
    private function assertNonceNotReplayed(array $claims): void
    {
        $secondsLeft = max(60, (int) ($claims['exp'] ?? 0) - now()->getTimestamp() + 60);

        if (! Cache::add('apple_identity_nonce:'.hash('sha256', (string) $claims['nonce']), 1, $secondsLeft)) {
            throw SocialLoginException::invalidToken();
        }
    }

    /**
     * Az az aud, amelyik a tokent kapta (a Bundle ID-k egyike) - a kód
     * beváltásához és a refresh token későbbi visszavonásához ugyanezzel a
     * kliens-azonosítóval kell hívni az Apple-t.
     *
     * @param  array<string, mixed>  $claims
     */
    private function clientIdOf(array $claims): string
    {
        return array_values(array_intersect((array) $claims['aud'], LoginMethods::appleBundleIds()))[0];
    }

    /**
     * @return array{id_token: string, refresh_token: string}
     *
     * @throws SocialLoginException
     */
    private function exchangeAuthorizationCode(string $code, string $clientId): array
    {
        try {
            $response = Http::asForm()->timeout(10)->connectTimeout(3)->post(self::TOKEN_URL, [
                'client_id' => $clientId,
                'client_secret' => $this->clientSecret->forClient($clientId),
                'code' => $code,
                'grant_type' => 'authorization_code',
            ]);
        } catch (ConnectionException $e) {
            throw SocialLoginException::providerUnavailable($e);
        }

        if ($response->serverError()) {
            throw SocialLoginException::providerUnavailable();
        }

        $idToken = $response->json('id_token');
        $refreshToken = $response->json('refresh_token');

        if (! $response->successful() || ! is_string($idToken) || ! is_string($refreshToken)) {
            // Az Apple hibakódja (pl. invalid_grant) nem érzékeny, a kód viszont igen.
            Log::warning('Az Apple authorization_code beváltása sikertelen', ['error' => $response->json('error')]);

            throw SocialLoginException::invalidToken();
        }

        return ['id_token' => $idToken, 'refresh_token' => $refreshToken];
    }
}
