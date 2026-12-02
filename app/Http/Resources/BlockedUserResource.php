<?php

namespace App\Http\Resources;

use App\Models\UserBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy letiltott user a listában (a user_blocks sor a betöltött partnerrel és
 * annak profiljával).
 *
 * @mixin UserBlock
 */
class BlockedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->blocked->id,
            'name' => $this->blocked->name,
            'avatar_url' => $this->blocked->profile?->avatarUrl(),
            'blocked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
