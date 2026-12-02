<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A POST /api/v1/auth/confirm válasza: a kényes végpontokhoz (X-Confirmation-Token
 * fejléc) kellő rövid életű token és az élettartama másodpercben - lásd
 * App\Services\ApiConfirmationService.
 *
 * @property array{token: string, expires_in: int} $resource
 */
class ConfirmationTokenResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'confirmation_token' => $this->resource['token'],
            'expires_in' => $this->resource['expires_in'],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
