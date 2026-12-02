<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A helymegosztás kapcsolójának eredménye (PATCH /account/location-sharing).
 *
 * @property array{enabled: bool} $resource
 */
class LocationSharingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['enabled' => $this->resource['enabled']];
    }
}
