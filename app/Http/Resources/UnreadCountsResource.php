<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az olvasatlan-számláló (App\Services\UnreadCountsService::forUser()): az
 * olvasatlan értesítések száma - az app ikonjelvényéhez és a harang
 * jelvényéhez. Az értesítés-számláló legfeljebb 200-ig számol.
 *
 * @property array{notifications: int} $resource
 */
class UnreadCountsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'notifications' => $this->resource['notifications'],
        ];
    }
}
