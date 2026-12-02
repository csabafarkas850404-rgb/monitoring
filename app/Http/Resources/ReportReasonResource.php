<?php

namespace App\Http\Resources;

use App\Enums\ReportReason;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A jelentés egy választható oka az app nyelvén (a kulcsot kell visszaküldeni a
 * POST /api/v1/users/{user}/report 'reason' mezőjében).
 *
 * @mixin ReportReason
 */
class ReportReasonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->value,
            'label' => $this->localizedLabel(),
        ];
    }
}
