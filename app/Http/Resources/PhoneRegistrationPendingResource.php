<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az igazolt, de még fiókkal nem rendelkező telefonszám válasza (POST /api/v1/
 * auth/phone/verify): status = registration_incomplete, a regisztrációt a
 * registration_token-nel kell befejezni (POST /api/v1/auth/phone/complete).
 * A megerősített szám maszkolva látszik (az űrlap fejlécéhez).
 *
 * @property array{registration_token: string, phone_masked: string} $resource
 */
class PhoneRegistrationPendingResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => 'registration_incomplete',
            'registration_token' => $this->resource['registration_token'],
            'registration_token_expires_in' => (int) config('login.sms.registration_ttl_minutes') * 60,
            'phone_masked' => $this->resource['phone_masked'],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
