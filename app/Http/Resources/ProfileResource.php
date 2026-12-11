<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A bejelentkezett user saját profilja (GET/PATCH /api/v1/profile és az
 * avatar-végpontok válasza). A teljes (a webes guarddal azonos módon betöltött)
 * userből épül; a profil hiányában is válaszol (üres mezők).
 *
 * A profilmezők (fióktípus, cégadatok, felhasználási cél, időzóna) az API-n csak olvashatók.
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
            'account_type' => $profile?->account_type?->value,
            'company_name' => $profile?->company_name,
            'website' => $profile?->website,
            'company_size' => $profile?->company_size?->value,
            'job_title' => $profile?->job_title,
            'use_case' => $profile?->use_case?->value,
            'timezone' => $profile?->timezone,
            'avatar_url' => $profile?->avatarUrl(),
        ];
    }
}
