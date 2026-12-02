<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy lájk eredménye (POST /api/v1/matches/{user}): létrejött-e a match, és a
 * lájk utáni havi keret.
 *
 * @property array{matched: bool, like_quota: array{limit: ?int, used: int, remaining: ?int, resets_at: string}} $resource
 */
class LikeResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'matched' => $this->resource['matched'],
            'like_quota' => LikeQuotaResource::make($this->resource['like_quota']),
        ];
    }
}
