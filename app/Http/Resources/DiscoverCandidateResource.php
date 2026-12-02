<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Felfedezés egy kártyája (App\Services\DiscoverService::candidateCards()).
 *
 * @property array{id: int, name: string, avatar_url: ?string} $resource
 */
class DiscoverCandidateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'avatar_url' => $this->resource['avatar_url'],
        ];
    }
}
