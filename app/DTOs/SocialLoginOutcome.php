<?php

namespace App\DTOs;

use App\Models\User;

/**
 * A mobilapp közösségi belépésének eredménye (lásd App\Services\Social\
 * MobileSocialLoginService): vagy egy beléptethető user, vagy egy új user
 * függő regisztrációja (registration_token) a befejezéshez, vagy a Facebook-
 * összekötés belépő linkes megerősítése.
 */
final readonly class SocialLoginOutcome
{
    /**
     * @param  list<string>  $removedSignInMethods  az aktiválatlan fiók átvétele miatt törölt belépési módok
     */
    private function __construct(
        public ?User $user,
        public array $removedSignInMethods,
        public ?string $registrationToken,
        public ?SocialIdentity $pending,
        public ?string $linkChallengeId = null,
    ) {}

    /**
     * @param  list<string>  $removedSignInMethods
     */
    public static function authenticated(User $user, array $removedSignInMethods = []): self
    {
        return new self($user, $removedSignInMethods, null, null);
    }

    public static function registrationIncomplete(string $registrationToken, SocialIdentity $pending): self
    {
        return new self(null, [], $registrationToken, $pending);
    }

    /**
     * Facebook: a meglévő fiókhoz kötés a cím tulajdonosának belépő linkes
     * megerősítésére vár (PendingSocialLinkService); a link beváltását
     * (POST /api/v1/auth/link/consume) a $challengeId köti az indító klienshez.
     */
    public static function emailConfirmationSent(string $challengeId): self
    {
        return new self(null, [], null, null, $challengeId);
    }

    public function requiresEmailConfirmation(): bool
    {
        return $this->linkChallengeId !== null;
    }

    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }
}
