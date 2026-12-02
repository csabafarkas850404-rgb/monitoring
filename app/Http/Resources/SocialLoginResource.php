<?php

namespace App\Http\Resources;

use App\DTOs\SocialLoginOutcome;
use App\DTOs\TokenPair;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A közösségi belépés (POST /api/v1/auth/social/{provider}) és a regisztráció
 * befejezésének (POST /api/v1/auth/social/complete) válasza, a "status" mező
 * szerint kétféle:
 *
 * - authenticated: a TokenPairResource mezői + removed_sign_in_methods (az
 *   aktiválatlan fiók átvétele miatt törölt belépési módok; az app erről
 *   tájékoztathatja a usert, mint a web figyelmeztetése);
 * - email_confirmation_required: Facebook, a címhez már van fiók - a cím tulajdonosának
 *   küldött belépő link beváltása (POST /api/v1/auth/link/consume a challenge_id-vel)
 *   lépteti be és köti össze a fiókot;
 * - registration_incomplete: új user, a regisztrációt a registration_token-nel
 *   kell befejezni. email: a provider címe (null, ha nem adott - ilyenkor
 *   email_required), name: javaslat az űrlap előtöltéséhez.
 *
 * @mixin SocialLoginOutcome
 */
class SocialLoginResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(SocialLoginOutcome $outcome, private readonly ?TokenPair $tokenPair = null)
    {
        parent::__construct($outcome);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->tokenPair !== null) {
            return [
                'status' => 'authenticated',
                ...(new TokenPairResource($this->tokenPair))->toArray($request),
                'removed_sign_in_methods' => $this->removedSignInMethods,
            ];
        }

        if ($this->requiresEmailConfirmation()) {
            return [
                'status' => 'email_confirmation_required',
                'message' => __('api-auth.social_link_by_email', ['provider' => __('account.sign_in_method_facebook')]),
                'challenge_id' => $this->linkChallengeId,
            ];
        }

        return [
            'status' => 'registration_incomplete',
            'registration_token' => $this->registrationToken,
            'registration_token_expires_in' => (int) config('login.social_app.registration_ttl_minutes') * 60,
            'email' => $this->pending->email,
            'email_required' => $this->pending->email === null,
            'name' => $this->pending->name,
        ];
    }

    /**
     * Token vagy regisztrációs token a válaszban: semmilyen cache-ben nem maradhat.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
