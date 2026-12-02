<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy QR-meghívó megtekintése: ki hívta meg a usert. A megtekintés nem használja
 * el a kódot. Ha a kód a sajátja (is_own_code), nem fogadhatja el.
 *
 * @property array{inviter_id: int, name: string, avatar_url: ?string, is_own_code: bool} $resource
 */
class QrInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'inviter' => [
                'id' => $this->resource['inviter_id'],
                'name' => $this->resource['name'],
                'avatar_url' => $this->resource['avatar_url'],
            ],
            'is_own_code' => $this->resource['is_own_code'],
        ];
    }
}
