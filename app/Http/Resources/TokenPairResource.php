<?php

namespace App\Http\Resources;

use App\DTOs\TokenPair;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A login/refresh válasza, az OAuth 2.0 token-válasz (RFC 6749 5.1)
 * mezőneveivel, "data" csomagolás nélkül.
 *
 * @mixin TokenPair
 */
class TokenPairResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_type' => 'Bearer',
            'access_token' => $this->accessToken->token,
            'expires_in' => $this->accessToken->claims->secondsUntilExpiry(),
            'refresh_token' => $this->refreshToken->plainTextToken,
            'refresh_token_expires_in' => (int) max(0, now()->diffInSeconds($this->refreshToken->expiresAt)),
        ];
    }

    /**
     * Tokent tartalmazó válasz semmilyen cache-ben nem maradhat
     * (RFC 6749 5.1).
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
