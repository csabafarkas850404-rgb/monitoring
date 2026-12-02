<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A GET /api/v1/realtime/token válasza: a booker-node websocket-belépő
 * (lásd App\Services\RealtimeSessionService) "data" csomagolás nélkül.
 *
 * @property array{token: string, expires_at: string, ws_url: string} $resource
 */
class RealtimeTokenResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array{token: string, expires_at: string, ws_url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource['token'],
            'expires_at' => $this->resource['expires_at'],
            'ws_url' => $this->resource['ws_url'],
        ];
    }

    /**
     * Belépő-token semmilyen cache-ben nem maradhat.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
    }
}
