<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApiEmailRequest;
use App\Http\Requests\ApiResetPasswordRequest;
use App\Http\Resources\StatusResource;
use App\Models\User;
use App\Services\PasswordResetService;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Elfelejtett jelszó a mobil API-n - a webes ForgotPasswordController és
 * ResetPasswordController megfelelői. A levél linkje a webes
 * password.reset route; a 2. fázis universal linkje nyitja meg az appban.
 */
class PasswordResetController extends Controller
{
    public function __construct(private readonly PasswordResetService $passwordReset) {}

    /**
     * POST /api/v1/auth/password/forgot - a válasz mindig egyforma, akár
     * létezik a cím, akár nem (a webes trait a nem létező címre hibát adna).
     */
    public function forgot(ApiEmailRequest $request): StatusResource
    {
        Password::sendResetLink(['email' => $request->validated('email')]);

        return new StatusResource(['status' => 'password_reset_requested', 'message' => __('api-auth.password_reset_requested')]);
    }

    /**
     * POST /api/v1/auth/password/reset - token, e-mail, új jelszó. A webhez
     * hasonlóan aktiválatlan fiókot átvesz, érvényteleníti a webes sessionöket
     * és visszavonja a refresh tokeneket (PasswordReset esemény), de nem léptet
     * be: az app az új jelszóval jelentkezik be.
     */
    public function reset(ApiResetPasswordRequest $request): StatusResource
    {
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'password_confirmation', 'token']),
            function (User $user, string $password): void {
                $this->passwordReset->complete($user, $password);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Hibás/lejárt token és ismeretlen cím ugyanazt a hibát kapja.
            throw ValidationException::withMessages(['token' => __('api-auth.password_reset_token_invalid')]);
        }

        return new StatusResource(['status' => 'password_reset', 'message' => __('api-auth.password_reset_done')]);
    }
}
