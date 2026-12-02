<?php

namespace App\Http\Resources;

use App\Enums\IllustratedAvatar;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy választható illusztrált avatar: a kulcsot kell visszaküldeni a
 * kiválasztáskor (POST /api/v1/profile/avatar/illustrated).
 *
 * @mixin IllustratedAvatar
 */
class IllustratedAvatarResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->value,
            'url' => $this->assetUrl(),
            'gender' => $this->gender(),
            'group' => $this->group(),
        ];
    }
}
