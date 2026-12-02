<?php

namespace App\Http\Controllers\Api;

use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiEmailRequest;
use App\Http\Requests\ApiVerifyEmailRequest;
use App\Http\Resources\StatusResource;
use App\Models\User;
use App\Services\ApiAuthSessionService;
use App\Services\EmailActivationBindingStore;
use App\Services\UnverifiedAccountClaimService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Az e-mail-cím aktiválása a mobil API-n - a webes VerificationController
 * megfelelői. Az aktiválás kötelező (EnsureEmailIsVerified), az aktiválatlan
 * fiók nem léphet be.
 */
class EmailVerificationController extends Controller
{
    /**
     * Hibás jelszó után ennyi próbálkozás engedett fiókonként, ennyi másodperces ablakban.
     */
    private const int PASSWORD_MAX_ATTEMPTS = 5;

    private const int PASSWORD_DECAY_SECONDS = 900;

    public function __construct(
        private readonly ApiAuthSessionService $session,
        private readonly UnverifiedAccountClaimService $claims,
        private readonly EmailActivationBindingStore $activationBindings,
    ) {}

    /**
     * POST /api/v1/auth/email/resend - új aktiváló levél e-mail-cím alapján.
     * A válasz mindig egyforma: nem derül ki, hogy létezik-e a fiók, vagy már
     * aktiválva van-e.
     */
    public function resend(ApiEmailRequest $request): StatusResource
    {
        $user = User::where('email', $request->validated('email'))->first();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return new StatusResource(['status' => 'verification_email_requested', 'message' => __('api-auth.verification_email_requested')]);
    }

    /**
     * POST /api/v1/auth/email/verify - az aktiváló levél aláírt linkjének
     * paraméterei (id, hash, expires, signature). Az aláírást és a lejáratot a
     * webes 'signed' middleware-rel azonos módon ellenőrizzük, a linkből
     * visszaépített URL-en.
     *
     * Hogy a fiókot ne az aktiválhassa, aki csak a postafiókot birtokolja (lásd
     * VerificationController::verify() indoklása): a jelszavas fiókhoz a jelszó
     * is kell; a jelszó nélküli fiók aktiválása átvétel (a többi belépési módja
     * törlődik), mint a belépő linknél és a jelszó-visszaállításnál - kivéve, ha a
     * kérés a regisztráló eszközéről jön: az a regisztráció válaszában kapott
     * activation_token-t küldi (lásd EmailActivationBindingStore).
     *
     * Minden hibás link (aláírás, lejárat, ismeretlen fiók, eltérő hash) ugyanazt a
     * választ kapja.
     */
    public function verify(ApiVerifyEmailRequest $request): StatusResource
    {
        $data = $request->validated();

        $this->assertLinkIsValid($data);

        $user = User::find($data['id']);

        if ($user === null || ! hash_equals((string) $data['hash'], sha1($user->getEmailForVerification()))) {
            $this->session->deny('invalid_verification_link');
        }

        if ($user->hasVerifiedEmail()) {
            return $this->verifiedResponse();
        }

        if ($user->password !== null) {
            $this->assertPasswordProvesAccountOwnership($user, $data['password'] ?? null);

            if ($user->markEmailAsVerified()) {
                event(new Verified($user));
            }
        } elseif ($this->activationBindings->matches($user, $data['activation_token'] ?? null)) {
            // A regisztráló eszközén nyílt meg a link (a regisztráció válaszának
            // activation_token-jével): a weben a belépett sessionben megnyitott
            // aktiváló linkkel egyenértékű, nem átvétel - a belépési módok megmaradnak.
            if ($user->markEmailAsVerified()) {
                event(new Verified($user));
            }

            $this->activationBindings->forget($user);
        } else {
            $this->claims->claim($user, LoginMethod::EmailVerification);
        }

        return $this->verifiedResponse();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertLinkIsValid(array $data): void
    {
        $url = route('verification.verify', [
            'id' => $data['id'],
            'hash' => $data['hash'],
            'expires' => $data['expires'],
            'signature' => $data['signature'],
        ]);

        if (! URL::hasValidSignature(Request::create($url))) {
            $this->session->deny('invalid_verification_link');
        }
    }

    /**
     * @throws ValidationException
     * @throws HttpResponseException
     */
    private function assertPasswordProvesAccountOwnership(User $user, ?string $password): void
    {
        $key = 'api_verify_password:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            throw new HttpResponseException(response()->json([
                'message' => __('auth.throttle', ['seconds' => $seconds]),
                'error' => 'too_many_requests',
            ], 429, ['Retry-After' => $seconds]));
        }

        if ($password === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, self::PASSWORD_DECAY_SECONDS);

            throw ValidationException::withMessages(['password' => __('api-auth.verification_password_required')]);
        }

        RateLimiter::clear($key);
    }

    private function verifiedResponse(): StatusResource
    {
        return new StatusResource(['status' => 'verified', 'message' => __('api-auth.email_verified')]);
    }
}
