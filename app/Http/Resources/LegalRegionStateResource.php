<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A jogi régió-ellenőrzés állapota: a kérés országa (a megbízható edge
 * fejlécéből), annak jogi régiója, a user alap- és ideiglenes régiója, és hogy
 * az ország egyik régióba sem tartozik-e (check_required: ilyenkor a user
 * megadja, hogy tartós költözés vagy ideiglenes utazás). A default_available
 * hamis, ha az ország nem adható meg tartósnak (ismeretlen, vagy a publikált
 * dokumentumok szövege hiányzik hozzá): ilyenkor csak az ideiglenes opció van. A régiók null-ok, ha az
 * ország ismeretlen.
 *
 * @property array{request_country: string, request_region: ?string, default_region_code: ?string, temp_region_code: ?string, check_required: bool, default_available: bool} $resource
 */
class LegalRegionStateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'request_country' => $this->resource['request_country'],
            'request_region' => $this->resource['request_region'],
            'default_region_code' => $this->resource['default_region_code'],
            'temp_region_code' => $this->resource['temp_region_code'],
            'check_required' => $this->resource['check_required'],
            'default_available' => $this->resource['default_available'],
        ];
    }
}
