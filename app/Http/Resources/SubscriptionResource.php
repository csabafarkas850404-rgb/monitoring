<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user csomagja CSAK OLVASHATÓ nézetben (GET /api/v1/subscription): aktuális
 * csomag, állapot, a keretek és a megújulás / megszűnés dátuma. Az appban nincs
 * fizetés, ezért ár, checkout, számlázási portál vagy vásárlási link NINCS a
 * válaszban (lásd App\Services\SubscriptionOverviewService). Az 'event_invites'
 * null, ha az esemény-meghívó csomagok ki vannak kapcsolva.
 *
 * @property array<string, mixed> $resource
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'private, no-store');
    }
}
