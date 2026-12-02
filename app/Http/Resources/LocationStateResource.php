<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A kézi helyzet állapota (GET /api/v1/location és a kézi beállítás válasza):
 * a manual_city a kézzel választott város (null = a GPS-pont az érvényes), a
 * manual_location_allowed pedig, hogy a csomag engedi-e a kézi választást.
 *
 * @property array{manual_city: ?array{id: int, name: string, country: string}, manual_location_allowed: bool} $resource
 */
class LocationStateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $city = $this->resource['manual_city'];

        return [
            'manual_city' => $city === null ? null : [
                'id' => $city['id'],
                'name' => $city['name'],
                'country' => $city['country'],
            ],
            'manual_location_allowed' => $this->resource['manual_location_allowed'],
        ];
    }
}
