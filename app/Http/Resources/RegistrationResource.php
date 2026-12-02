<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Az új fiók létrehozásának válasza (POST /api/v1/auth/register és a nem
 * igazolt címmel befejezett közösségi regisztráció): 201, TOKEN NÉLKÜL, mert
 * az aktiválatlan fiók nem léphet be. Az aktiváló levél már úton van.
 *
 * Jelszó nélküli regisztrációnál (SMS, közösségi belépés megadott címmel) az
 * activation_token-t is tartalmazza: az app ezt küldi vissza az aktiválásnál
 * (POST /api/v1/auth/email/verify), így a saját regisztrációjának aktiválása
 * nem számít átvételnek - lásd App\Services\EmailActivationBindingStore.
 *
 * @mixin User
 */
class RegistrationResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(User $user, private readonly ?string $activationToken = null)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => 'verification_required',
            'message' => __('api-auth.registered_verification_sent'),
            'email' => $this->email,
            ...($this->activationToken !== null ? ['activation_token' => $this->activationToken] : []),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Pragma', 'no-cache');
    }
}
