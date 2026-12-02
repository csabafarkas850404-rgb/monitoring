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
 * A gender_editable / birthdate_editable jelzi, hogy a mező még megadható (az
 * egyszer megadott nem és születési dátum nem módosítható).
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
            'gender' => $profile?->gender?->value,
            'birthdate' => $profile?->birthdate?->toDateString(),
            'looking_for' => $profile?->looking_for?->value,
            'avatar_url' => $profile?->avatarUrl(),
            'illustrated_avatar_key' => $profile?->illustrated_avatar_key?->value,
            'onboarding_step' => OnboardingStep::forProfile($profile)->value,
            'profile_complete' => $profile?->isComplete() ?? false,
            'gender_editable' => $profile?->gender === null,
            'birthdate_editable' => $profile?->birthdate === null,
        ];
    }
}
