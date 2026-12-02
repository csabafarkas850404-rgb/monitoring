<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A frissen kiállított QR-meghívó (POST /api/v1/qr/invitations): a kód, a QR-ban
 * kódolt elfogadó link (az app ezt rajzolja QR-képpé, és ez a deep link is), a
 * lejárat és a megmaradt keret. A kód egyszer használatos.
 *
 * @property array{code: string, url: string, expires_at: Carbon, quota: array<string, mixed>} $resource
 */
class QrInvitationIssuedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->resource['code'],
            'url' => $this->resource['url'],
            'expires_at' => $this->resource['expires_at']->toIso8601String(),
            'quota' => $this->resource['quota'],
        ];
    }
}
