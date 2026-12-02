<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A havi lájk-keret állapota (App\Services\LikeQuotaService::snapshot()): a
 * limit és a remaining null, ha a keret korlátlan. Csak olvasható adat, a
 * csomagváltásra nincs link.
 *
 * @property array{limit: ?int, used: int, remaining: ?int, resets_at: string} $resource
 */
class LikeQuotaResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'limit' => $this->resource['limit'],
            'used' => $this->resource['used'],
            'remaining' => $this->resource['remaining'],
            'resets_at' => $this->resource['resets_at'],
        ];
    }
}
