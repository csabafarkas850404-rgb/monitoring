<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use App\Exceptions\SocialLoginException;
use App\Http\Requests\SocialLoginRequest;

/**
 * A mobilapp natív közösségi tokenjéből ellenőrzött identitást készít,
 * providerenként a megfelelő ellenőrzővel.
 */
class SocialTokenVerifier
{
    public function __construct(
        private readonly GoogleIdTokenVerifier $google,
        private readonly FacebookAccessTokenVerifier $facebook,
        private readonly AppleAuthService $apple,
    ) {}

    /**
     * @throws SocialLoginException
     */
    public function identityFor(string $provider, SocialLoginRequest $request): SocialIdentity
    {
        return match ($provider) {
            'google' => $this->google->identityFor($request->string('id_token')->value()),
            'facebook' => $this->facebook->identityFor($request->string('access_token')->value()),
            'apple' => $this->apple->identityFor(
                $request->string('identity_token')->value(),
                $request->string('nonce')->value(),
                $request->string('authorization_code')->value(),
                $request->input('name'),
            ),
        };
    }
}
