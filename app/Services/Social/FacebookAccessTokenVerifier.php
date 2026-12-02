<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use App\Exceptions\SocialLoginException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * A natív Facebook-belépés access tokenjének ellenőrzése (POST /api/v1/auth/
 * social/facebook). Egy Facebook access token bármelyik Facebook-appra
 * szólhat, ezért a Graph API debug_token végpontján ellenőrizzük, hogy a
 * token érvényes, felhasználói token, és a MI appunké (app_id); csak ezután
 * kérjük le a felhasználót (Socialite userFromToken, appsecret_proof-fal).
 */
class FacebookAccessTokenVerifier
{
    private const string DEBUG_TOKEN_URL = 'https://graph.facebook.com/debug_token';

    /**
     * @throws SocialLoginException
     */
    public function identityFor(string $accessToken): SocialIdentity
    {
        $this->assertTokenBelongsToThisApp($accessToken);

        try {
            $user = Socialite::driver('facebook')->fields(['id', 'email'])->userFromToken($accessToken);
        } catch (Throwable $e) {
            throw SocialLoginException::invalidToken($e);
        }

        $email = filled($user->getEmail()) ? $user->getEmail() : null;

        return new SocialIdentity(
            provider: 'facebook',
            id: (string) $user->getId(),
            email: $email,
            // A webes belépéssel azonos feltevés: a Facebook csak megerősített címet ad vissza.
            emailVerified: $email !== null,
        );
    }

    /**
     * @throws SocialLoginException
     */
    private function assertTokenBelongsToThisApp(string $accessToken): void
    {
        $appId = (string) config('services.facebook.client_id');

        try {
            $response = Http::timeout(5)->connectTimeout(3)->acceptJson()->get(self::DEBUG_TOKEN_URL, [
                'input_token' => $accessToken,
                'access_token' => $appId.'|'.config('services.facebook.client_secret'),
            ]);
        } catch (ConnectionException $e) {
            throw SocialLoginException::providerUnavailable($e);
        }

        if ($response->serverError()) {
            throw SocialLoginException::providerUnavailable();
        }

        $data = $response->json('data');

        if (! $response->successful()
            || ! is_array($data)
            || ($data['is_valid'] ?? false) !== true
            || (string) ($data['app_id'] ?? '') !== $appId
            || ($data['type'] ?? 'USER') !== 'USER') {
            throw SocialLoginException::invalidToken();
        }
    }
}
