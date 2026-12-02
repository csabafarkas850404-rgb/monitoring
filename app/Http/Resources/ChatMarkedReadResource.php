<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy beszélgetés olvasottnak jelölésének eredménye: hány üzenet lett olvasott.
 *
 * @property array{marked_read: int} $resource
 */
class ChatMarkedReadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['marked_read' => $this->resource['marked_read']];
    }
}
