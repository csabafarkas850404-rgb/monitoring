<?php

namespace App\Http\Resources;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy összekapcsolt közösségi fiók (Google/Facebook/Apple). A provider-oldali
 * azonosítót és a tokeneket nem adja ki.
 *
 * @mixin SocialAccount
 */
class SocialAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'linked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
