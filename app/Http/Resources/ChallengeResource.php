<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Egy kód- vagy linkküldés válasza a mobil API-n (POST /api/v1/auth/phone/send,
 * /phone/resend, /link/send, /account/phone, /account/phone/resend): az
 * azonosító (challenge_id), amit az app a folytatáshoz (verify, resend,
 * link/consume) visszaküld, és az újraküldésig hátralévő másodpercek.
 *
 * @property array{challenge_id: string, resend_after: int} $resource
 */
class ChallengeResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'challenge_id' => $this->resource['challenge_id'],
            'resend_after' => $this->resource['resend_after'],
        ];
    }

    /**
     * A challenge_id a kód ellenőrzésének kulcsa: semmilyen cache-ben nem maradhat.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
