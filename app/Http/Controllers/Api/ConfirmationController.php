<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiAuthException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Http\Requests\ApiConfirmRequest;
use App\Http\Resources\ConfirmationTokenResource;
use App\Http\Resources\StatusResource;
use App\Services\ApiConfirmationService;
use App\Services\IdentityConfirmationCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Megerősítés kényes művelethez a mobil API-n - a webes password.confirm
 * (Auth\ConfirmPasswordController) megfelelője. Jelszavas usernél a jelszó,
 * jelszó nélkülinél (social, belépő link, telefon) az e-mailben küldött kód
 * (IdentityConfirmationCodeService). A válasz rövid életű confirmation_token,
 * a userhez és a JWT sid-jéhez kötve (ApiConfirmationService); a kényes
 * végpontok az X-Confirmation-Token fejlécben várják (RequireApiConfirmation).
 *
 * Mindkét végpont a teljes usert használja ('api.gates' állítja be): a
 * JWT-claimekből épített részleges usernek nincs jelszava.
 */
class ConfirmationController extends Controller
{
    public function __construct(
        private readonly ApiConfirmationService $confirmations,
        private readonly IdentityConfirmationCodeService $confirmationCodes,
    ) {}

    /**
     * POST /api/v1/auth/confirm - {password} jelszavas, {code} jelszó nélküli usernél.
     *
     * @throws ApiAuthException
     * @throws ValidationException
     */
    public function confirm(ApiConfirmRequest $request): ConfirmationTokenResource
    {
        $user = $request->user();

        if ($this->confirmationCodes->isAvailableFor($user)) {
            if ($this->confirmationCodes->isLockedOut($user)) {
                throw ApiAuthException::confirmationLocked($this->confirmationCodes->lockoutSecondsRemaining($user));
            }

            if (! $this->confirmationCodes->verifyCode($user, $request->validated('code'))) {
                throw ValidationException::withMessages(['code' => __('auth.confirm_code.invalid')]);
            }
        } elseif (! Hash::check($request->validated('password'), (string) $user->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }

        return new ConfirmationTokenResource($this->confirmations->issue($user, JwtAuthMiddleware::claims($request)->sessionId));
    }

    /**
     * POST /api/v1/auth/confirm/code - az e-mailes kód küldése jelszó nélküli
     * usernek. Jelszavas usernél 404: ott a jelszó az erősebb faktor, egy
     * e-mail-kód azt gyengítené.
     *
     * @throws ApiAuthException
     */
    public function sendCode(Request $request): StatusResource
    {
        $user = $request->user();

        abort_unless($this->confirmationCodes->isAvailableFor($user), 404);

        if (! $this->confirmationCodes->sendCode($user)) {
            throw ApiAuthException::resendWait($this->confirmationCodes->resendSecondsRemaining($user), 'auth.confirm_code.resend_wait');
        }

        return new StatusResource([
            'status' => 'confirmation_code_sent',
            'message' => __('auth.confirm_code.sent', ['email' => $user->email]),
            'resend_after' => $this->confirmationCodes->resendSecondsRemaining($user),
        ]);
    }
}
