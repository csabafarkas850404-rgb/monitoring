<?php

namespace App\Http\Resources;

use App\Enums\OnboardingStep;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A bejelentkezett user saját profilja (GET/PATCH /api/v1/profile és az
 * avatar-végpontok válasza). A teljes (a webes guarddal azonos módon betöltött)
 * userből épül; a profil hiányában is válaszol (üres mezők, onboarding_step:
 * details).
 *
 * A birthdate_editable jelzi, hogy a mező még megadható (az egyszer megadott
 * születési dátum nem módosítható).
 *
 * @mixin User
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'birthdate' => $profile?->birthdate?->toDateString(),
            'avatar_url' => $profile?->avatarUrl(),
            'onboarding_step' => OnboardingStep::forProfile($profile)->value,
            'profile_complete' => $profile?->isComplete() ?? false,
            'birthdate_editable' => $profile?->birthdate === null,
        ];
    }
}
