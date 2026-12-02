<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApiRegisterRequest;
use App\Http\Resources\RegistrationResource;
use App\Services\UserRegistrationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/auth/register - jelszavas regisztráció a mobil API-n. A webes
 * App\Http\Controllers\Auth\RegisterController-rel közös a mezők szabálya és a
 * fiók létrehozása (UserRegistrationService), Turnstile nélkül.
 *
 * A válasz 201, token nélkül: az aktiválatlan fiók nem léphet be. A Registered
 * esemény küldi az aktiváló levelet (aláírt link, lásd POST /api/v1/auth/email/verify).
 */
class RegisterController extends Controller
{
    public function __construct(private readonly UserRegistrationService $registration) {}

    public function __invoke(ApiRegisterRequest $request): JsonResponse
    {
        $user = $this->registration->registerWithPassword($request->validated());

        event(new Registered($user));

        return (new RegistrationResource($user))->response()->setStatusCode(201);
    }
}
