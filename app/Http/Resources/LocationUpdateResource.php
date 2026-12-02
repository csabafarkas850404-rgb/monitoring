<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A koordináta beküldésének eredménye (POST /api/v1/location): 'updated'
 * igaz, ha a pont ténylegesen írásra került (a küszöbök - legalább 5 perc,
 * legalább 1 km elmozdulás - miatt a legtöbb beküldés hamis, ez nem hiba).
 *
 * @property array{updated: bool} $resource
 */
class LocationUpdateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['updated' => $this->resource['updated']];
    }
}
