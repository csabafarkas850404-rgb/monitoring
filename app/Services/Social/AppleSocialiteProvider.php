<?php

namespace App\Services\Social;

use App\Exceptions\SocialLoginException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * Sign in with Apple a weben (OAuth 2.0 / OIDC kódos folyamat) - saját
 * Socialite provider, csomag nélkül. Lásd config/services.php 'apple'.
 *
 * Az Apple sajátosságai:
 * - a kliens-titok egy ES256-tal aláírt JWT (AppleClientSecret), nem statikus;
 * - e-mail/név scope mellett kötelező a response_mode=form_post: az Apple a
 *   visszatérési címre POST-ol (lásd a social.apple.callback route, ami a
 *   kódot és a state-et átirányítja a GET callbackre);
 * - nincs userinfo végpont: a felhasználó az id_token claim-jeiből jön, amit a
 *   JWKS-sel ellenőrzünk (iss, aud = a Services ID, lejárat) és a sessionben
 *   tárolt nonce-szal egyeztetünk.
 */
class AppleSocialiteProvider extends AbstractProvider implements ProviderInterface
{
    private const string AUTH_URL = 'https://appleid.apple.com/auth/authorize';

    private const string TOKEN_URL = 'https://appleid.apple.com/auth/token';

    private const string JWKS_URL = 'https://appleid.apple.com/auth/keys';

    private const string NONCE_SESSION_KEY = 'apple_login_nonce';

    protected $scopes = ['email'];

    protected $scopeSeparator = ' ';

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase(self::AUTH_URL, $state);
    }

    /**
     * @param  string|null  $state
     */
    protected function getCodeFields($state = null): array
    {
        $nonce = Str::random(40);
        $this->request->session()->put(self::NONCE_SESSION_KEY, $nonce);

        return array_merge(parent::getCodeFields($state), [
            'response_mode' => 'form_post',
            'nonce' => $nonce,
        ]);
    }

    protected function getTokenUrl(): string
    {
        return self::TOKEN_URL;
    }

    protected function getTokenFields($code): array
    {
        return array_merge(parent::getTokenFields($code), [
            'client_secret' => app(AppleClientSecret::class)->forClient($this->clientId),
        ]);
    }

    /**
     * A felhasználó az id_token-ből jön (nincs userinfo végpont), ezért a
     * token-csere válaszából dolgozunk, nem a getUserByToken()-ből.
     */
    public function user(): \Laravel\Socialite\Contracts\User
    {
        if ($this->user) {
            return $this->user;
        }

        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }

        $response = $this->getAccessTokenResponse($this->getCode());
        $idToken = Arr::get($response, 'id_token');

        if (! is_string($idToken)) {
            throw new InvalidStateException;
        }

        $claims = $this->verifiedClaims($idToken);
        $this->user = $this->mapUserToObject($claims);

        return $this->user->setToken(Arr::get($response, 'access_token'))
            ->setRefreshToken(Arr::get($response, 'refresh_token'))
            ->setExpiresIn(Arr::get($response, 'expires_in'));
    }

    protected function getUserByToken($token): array
    {
        return $this->verifiedClaims($token, checkNonce: false);
    }

    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['sub'],
            'nickname' => null,
            'name' => null,
            'email' => isset($user['email']) && is_string($user['email']) && $user['email'] !== '' ? $user['email'] : null,
            'avatar' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidStateException
     */
    private function verifiedClaims(string $idToken, bool $checkNonce = true): array
    {
        try {
            $claims = app(OidcIdTokenVerifier::class)->verify($idToken, self::JWKS_URL, [AppleClientSecret::AUDIENCE], [(string) $this->clientId]);
        } catch (SocialLoginException $e) {
            throw new InvalidStateException($e->getMessage(), 0, $e);
        }

        if ($checkNonce) {
            $expected = $this->request->session()->pull(self::NONCE_SESSION_KEY);

            if (! is_string($expected) || ! is_string($claims['nonce'] ?? null) || ! hash_equals($expected, $claims['nonce'])) {
                throw new InvalidStateException;
            }
        }

        return $claims;
    }
}
