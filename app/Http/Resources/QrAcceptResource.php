<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az elfogadott QR-meghívó eredménye: a match a meghívóval létrejött, a havi
 * lájk-keret egy egységgel fogyott (a QR-meghívó lájkkal egyenértékű).
 *
 * @property array{matched_user_id: int, like_quota: array<string, mixed>} $resource
 */
class QrAcceptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'matched_user_id' => $this->resource['matched_user_id'],
            'like_quota' => $this->resource['like_quota'],
        ];
    }
}
