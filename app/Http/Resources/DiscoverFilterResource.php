<?php

namespace App\Http\Resources;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Felfedezés mentett szűrője (Profile::discoverFilter()): a 'set' hamis, amíg
 * a user nem mentett szűrőt (a looking_for ilyenkor null). A szélső értékek
 * (kor 18 és 99, a legnagyobb távolság) "nincs korlát"-ot jelentenek. A
 * 'bounds' a beállítható tartomány az app csúszkáihoz.
 *
 * @property array{set: bool, looking_for: ?string, age_min: int, age_max: int, distance_min: int, distance_max: int} $resource
 */
class DiscoverFilterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'set' => $this->resource['set'],
            'looking_for' => $this->resource['looking_for'],
            'age_min' => $this->resource['age_min'],
            'age_max' => $this->resource['age_max'],
            'distance_max' => $this->resource['distance_max'],
            'bounds' => [
                'age_min' => Profile::FILTER_AGE_MIN,
                'age_max' => Profile::FILTER_AGE_MAX,
                'distance_max' => Profile::filterDistanceMax(),
            ],
        ];
    }
}
