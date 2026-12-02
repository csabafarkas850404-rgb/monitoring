<?php

namespace App\Http\Resources;

use App\Enums\OnboardingStep;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az onboarding állapota (GET /api/v1/onboarding és a lépések válasza): a soron
 * következő lépés (details -> avatar -> complete), a kész részek, és a
 * születési dátum választó felső határa (max_birthdate: a minimális kor
 * szerinti legkésőbbi nap).
 *
 * @mixin User
 */
class OnboardingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'step' => OnboardingStep::forProfile($profile)->value,
            'has_personal_details' => $profile?->hasPersonalDetails() ?? false,
            'has_avatar' => $profile?->hasAvatar() ?? false,
            'profile_complete' => $profile?->isComplete() ?? false,
            'minimum_age' => User::MINIMUM_AGE_YEARS,
            'max_birthdate' => now()->subYears(User::MINIMUM_AGE_YEARS)->toDateString(),
        ];
    }
}
