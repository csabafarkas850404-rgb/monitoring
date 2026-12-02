<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Egyszerű állapotválasz, "data" csomagolás nélkül: {status, message}. Az
 * aktiválás, az újraküldés és a jelszó-visszaállítás végpontjai használják.
 * A "mindig egyforma válasz" végpontoknál (resend, forgot) a status és a
 * message nem függ attól, hogy létezik-e a cím.
 *
 * A 'resend_after' (másodperc) nem kötelező: ahol a végpont kódot vagy linket küld
 * (megerősítő kód), az újraküldésig hátralévő időt adja.
 *
 * @property array{status: string, message: string, resend_after?: int} $resource
 */
class StatusResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['status', 'message', 'resend_after']);
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
    }
}
