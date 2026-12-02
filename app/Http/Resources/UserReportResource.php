<?php

namespace App\Http\Resources;

use App\Models\UserReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy leadott jelentés visszaigazolása (POST /api/v1/users/{user}/report). A
 * elbírálás állapotát nem adjuk vissza: azt a support kezeli.
 *
 * @mixin UserReport
 */
class UserReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
