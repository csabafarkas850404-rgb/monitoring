<?php

namespace App\Http\Controllers\Api;

use App\DTOs\PhoneChallenge;
use App\Enums\AbuseSignalKind;
use App\Enums\LoginMethod;
use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Enums\PhoneLoginStatus;
use App\Exceptions\ApiAuthException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCompletePhoneRegistrationRequest;
use App\Http\Requests\ApiPhoneChallengeRequest;
use App\Http\Requests\ApiSendPhoneCodeRequest;
use App\Http\Requests\ApiVerifyPhoneCodeRequest;
use App\Http\Resources\AuthenticatedSessionResource;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\PhoneRegistrationPendingResource;
use App\Http\Resources\RegistrationResource;
use App\Http\Resources\StatusResource;
use App\Models\User;
use App\Services\AbuseSignalService;
use App\Services\ApiAuthSessionService;
use App\Services\EmailActivationBindingStore;
use App\Services\LegalComplianceService;
use App\Services\PendingPhoneRegistrationStore;
use App\Services\PhoneChallengeStore;
use App\Services\PhoneCodeService;
use App\Services\PhoneLoginService;
use App\Services\RefreshTokenService;
use App\Services\UserRegistrationService;
use App\Support\AuditContext;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Belépés/regisztráció telefonszámmal, SMS-kóddal a mobil API-n - a webes
 * Auth\PhoneLoginController megfelelője, session nélkül. A kód a webes
 * session helyett a szerver által kiadott challenge_id-hez kötött (lásd
 * App\Services\PhoneChallengeStore). A limitek (újraküldési várakozás, napi
 * limitek, ország-lista) és a döntések (régóta nem igazolt szám e-mailes
 * megerősítése) a webessel közösek: PhoneCodeService, PhoneLoginService.
 */
class PhoneLoginController extends Controller
{
    public function __construct(
        private readonly PhoneCodeService $phoneCodes,
        private readonly PhoneChallengeStore $challenges,
        private readonly PhoneLoginService $phoneLogin,
        private readonly LegalComplianceService $legalCompliance,
        private readonly ApiAuthSessionService $session,
        private readonly RefreshTokenService $refreshTokens,
        private readonly PendingPhoneRegistrationStore $pending,
        private readonly UserRegistrationService $registration,
        private readonly AbuseSignalService $abuseSignals,
        private readonly EmailActivationBindingStore $activationBindings,
    ) {}

    /**
     * POST /api/v1/auth/phone/send - SMS-kód a megadott számra; új challenge_id.
     *
     * @throws ApiAuthException
     */
    public function send(ApiSendPhoneCodeRequest $request): ChallengeResource
    {
        $phoneNumber = $this->phoneLogin->resolveNumber(
            $request->validated('phone'),
            strtoupper((string) ($request->validated('country_code') ?? $this->legalCompliance->getRequestCountry())),
        );

        // A challenge csak a sikeres küldés után kerül a tárba, de az azonosító a
        // küldés ELŐTT kell: a kód ehhez kötődik.
        $challengeId = $this->challenges->newId();

        $this->sendOrFail($phoneNumber, $challengeId, 'auth.phone_login.daily_limit');
        $this->challenges->put($challengeId, new PhoneChallenge($phoneNumber, PhoneCodePurpose::Login));

        return $this->challengeResponse($phoneNumber, $challengeId);
    }

    /**
     * POST /api/v1/auth/phone/resend - új kód ugyanarra a számra, ugyanazzal a
     * challenge_id-vel (a várakozási idő és a napi limitek ugyanúgy érvényesek).
     *
     * @throws ApiAuthException
     */
    public function resend(ApiPhoneChallengeRequest $request): ChallengeResource
    {
        $challengeId = $request->validated('challenge_id');
        $challenge = $this->challenges->find($challengeId, PhoneCodePurpose::Login) ?? throw ApiAuthException::challengeExpired();

        $this->sendOrFail($challenge->phoneNumber, $challengeId, 'auth.phone_login.daily_limit');
        $this->challenges->put($challengeId, $challenge);

        return $this->challengeResponse($challenge->phoneNumber, $challengeId);
    }

    /**
     * POST /api/v1/auth/phone/verify - a kód ellenőrzése. Ismert szám: token
     * pár; új szám: registration_incomplete a registration_token-nel; régóta
     * nem igazolt szám: email_confirmation_required (a fiók e-mail-címére
     * belépő link ment, a POST /api/v1/auth/link/consume ugyanezzel a
     * challenge_id-vel fejezi be).
     *
     * @throws ApiAuthException
     */
    public function verify(ApiVerifyPhoneCodeRequest $request): JsonResponse
    {
        $challengeId = $request->validated('challenge_id');
        $challenge = $this->challenges->find($challengeId, PhoneCodePurpose::Login) ?? throw ApiAuthException::challengeExpired();

        if (! $this->phoneCodes->verifyCode($challenge->phoneNumber, $request->validated('code'), $challengeId, PhoneCodePurpose::Login)) {
            throw ValidationException::withMessages(['code' => __('auth.phone_login.invalid_code')]);
        }

        $this->challenges->forget($challengeId);

        $outcome = $this->phoneLogin->handleVerifiedNumber($challenge->phoneNumber, $challengeId);

        return match ($outcome->status) {
            PhoneLoginStatus::SignedIn => $this->signIn($outcome->user, $challenge->phoneNumber),
            PhoneLoginStatus::EmailConfirmationSent => (new StatusResource([
                'status' => 'email_confirmation_required',
                'message' => __('api-auth.phone_reconfirm_by_email'),
            ]))->response(),
            PhoneLoginStatus::EmailConfirmationUnavailable => throw ApiAuthException::phoneReconfirmUnavailable(),
            PhoneLoginStatus::NewUser => (new PhoneRegistrationPendingResource([
                'registration_token' => $this->pending->put($challenge->phoneNumber),
                'phone_masked' => PhoneNumber::mask($challenge->phoneNumber),
            ]))->response(),
        };
    }

    /**
     * POST /api/v1/auth/phone/complete - a regisztráció befejezése a webes
     * /register/phone/complete mezőivel. Az e-mail-címet a user adja, az nem
     * igazolt: 201 token nélkül, az aktiváló levél után lehet belépni (az
     * activation_token-nel a saját aktiválás nem számít átvételnek).
     *
     * @throws ApiAuthException
     */
    public function complete(ApiCompletePhoneRegistrationRequest $request): JsonResponse
    {
        $phoneNumber = $request->pendingPhone();
        $data = $request->validated();

        // A kód ellenőrzése óta más is regisztrálhatott ugyanezzel a számmal.
        if (User::findByPhone($phoneNumber)) {
            $this->pending->forget($data['registration_token']);

            throw ApiAuthException::phoneTaken();
        }

        try {
            // Tiltott fiók telefonszámával regisztráló új fiók korlátozott lesz
            // (admin dönt) - lásd AbuseSignalService. A userrel egy tranzakcióban
            // (lásd UserRegistrationService::registerPasswordless()).
            $user = $this->registration->registerPasswordless(
                $data,
                $data['email'],
                false,
                $phoneNumber,
                fn (User $user) => $this->abuseSignals->recordAndEnforce($user, AbuseSignalKind::Phone, $phoneNumber),
            );
        } catch (UniqueConstraintViolationException) {
            // Egy párhuzamos, dupla beküldés már létrehozta a fiókot.
            throw ApiAuthException::phoneTaken();
        }

        $this->pending->forget($data['registration_token']);

        // A beírt e-mail-cím aktiváló levelét a Registered esemény küldi.
        event(new Registered($user));

        return (new RegistrationResource($user, $this->activationBindings->issue($user)))->response()->setStatusCode(201);
    }

    /**
     * @throws ApiAuthException
     */
    private function signIn(User $user, string $phoneNumber): JsonResponse
    {
        $this->session->ensureUserMayAuthenticate($user);
        $this->session->ensureEmailIsVerified($user);

        $issued = $this->refreshTokens->issue($user);

        // A kód ellenőrzése és a token beírása között egy fiókátvétel
        // (UnverifiedAccountClaimService::claim()) törölhette a telefonszámot és
        // visszavonhatta a refresh tokeneket - a most beírt token ezt a
        // visszavonást túlélné. Ezért kiadás UTÁN, az írási kapcsolatról még
        // egyszer megnézzük a számot (lásd AuthController::login()).
        $currentHash = User::query()->useWritePdo()->whereKey($user->id)->value('phone_hash');

        if (! is_string($currentHash) || ! hash_equals($currentHash, PhoneNumber::hash($phoneNumber))) {
            $this->refreshTokens->revokeFamily($user->id, $issued->familyId);

            throw ApiAuthException::challengeExpired();
        }

        app(AuditContext::class)->loggingInWith(LoginMethod::Sms);
        event(new Login('jwt', $user, false));

        return (new AuthenticatedSessionResource($this->session->tokenPair($issued)))->response();
    }

    /**
     * Kiküldi a kódot, a webes PhoneLoginController::sendCodeAndRedirect()
     * kimeneteivel: sikertelen küldésnél (várakozás, napi limit) 429, globális SMS-keret esetén 503.
     *
     * @throws ApiAuthException
     */
    private function sendOrFail(string $phoneNumber, string $challengeId, string $dailyLimitMessageKey): void
    {
        match ($this->phoneCodes->sendCode($phoneNumber, $challengeId, PhoneCodePurpose::Login)) {
            PhoneCodeSendStatus::Sent => null,
            PhoneCodeSendStatus::ResendWait => throw ApiAuthException::resendWait(
                $this->phoneCodes->resendSecondsRemaining($phoneNumber, $challengeId, PhoneCodePurpose::Login),
                'auth.phone_login.resend_wait',
            ),
            PhoneCodeSendStatus::DailyLimitReached => throw ApiAuthException::smsDailyLimit($dailyLimitMessageKey),
            PhoneCodeSendStatus::GloballyUnavailable => throw ApiAuthException::smsTemporarilyUnavailable(),
        };
    }

    private function challengeResponse(string $phoneNumber, string $challengeId): ChallengeResource
    {
        return new ChallengeResource([
            'challenge_id' => $challengeId,
            'resend_after' => $this->phoneCodes->resendSecondsRemaining($phoneNumber, $challengeId, PhoneCodePurpose::Login),
        ]);
    }
}
