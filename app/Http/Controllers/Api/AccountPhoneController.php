<?php

namespace App\Http\Controllers\Api;

use App\DTOs\PhoneChallenge;
use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Exceptions\ApiAuthException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiPhoneChallengeRequest;
use App\Http\Requests\ApiSendPhoneCodeRequest;
use App\Http\Requests\ApiVerifyPhoneCodeRequest;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\StatusResource;
use App\Models\User;
use App\Services\AccountPhoneService;
use App\Services\LegalComplianceService;
use App\Services\PhoneChallengeStore;
use App\Services\PhoneCodeService;
use App\Services\PhoneLoginService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Telefonszám hozzáadása a meglévő fiókhoz (SMS-kóddal igazolva) és
 * eltávolítása a mobil API-n - a webes AccountPhoneController megfelelője. A
 * kód a challenge_id-hez (és a userhez) kötött; minden végpont friss
 * megerősítést kér (api.confirmed), mint a webes password.confirm. A szabályok
 * (foglalt szám, utolsó belépési mód, visszaélés-jel) a webessel közösek:
 * App\Services\AccountPhoneService.
 */
class AccountPhoneController extends Controller
{
    public function __construct(
        private readonly PhoneCodeService $phoneCodes,
        private readonly PhoneChallengeStore $challenges,
        private readonly PhoneLoginService $phoneLogin,
        private readonly AccountPhoneService $accountPhones,
        private readonly LegalComplianceService $legalCompliance,
    ) {}

    /**
     * POST /api/v1/account/phone - SMS-kód a hozzáadandó számra; új challenge_id.
     *
     * Hogy a szám egy másik fiókhoz tartozik-e, szándékosan csak a kód
     * ellenőrzése után derül ki (lásd verify()).
     *
     * @throws ApiAuthException
     */
    public function send(ApiSendPhoneCodeRequest $request): ChallengeResource
    {
        $phoneNumber = $this->phoneLogin->resolveNumber(
            $request->validated('phone'),
            strtoupper((string) ($request->validated('country_code') ?? $this->legalCompliance->getRequestCountry())),
        );

        $challengeId = $this->challenges->newId();

        $this->sendOrFail($phoneNumber, $challengeId);
        $this->challenges->put($challengeId, new PhoneChallenge($phoneNumber, PhoneCodePurpose::AccountPhone, $request->user()->id));

        return $this->challengeResponse($phoneNumber, $challengeId);
    }

    /**
     * POST /api/v1/account/phone/resend - új kód ugyanarra a számra.
     *
     * @throws ApiAuthException
     */
    public function resend(ApiPhoneChallengeRequest $request): ChallengeResource
    {
        $challengeId = $request->validated('challenge_id');
        $challenge = $this->challenges->find($challengeId, PhoneCodePurpose::AccountPhone, $request->user()->id) ?? throw ApiAuthException::challengeExpired();

        $this->sendOrFail($challenge->phoneNumber, $challengeId);
        $this->challenges->put($challengeId, $challenge);

        return $this->challengeResponse($challenge->phoneNumber, $challengeId);
    }

    /**
     * POST /api/v1/account/phone/verify - a kód ellenőrzése, a szám felvétele.
     *
     * @throws ApiAuthException
     * @throws ValidationException
     */
    public function verify(ApiVerifyPhoneCodeRequest $request): StatusResource
    {
        $userId = $request->user()->id;
        $challengeId = $request->validated('challenge_id');
        $challenge = $this->challenges->find($challengeId, PhoneCodePurpose::AccountPhone, $userId) ?? throw ApiAuthException::challengeExpired();

        if (! $this->phoneCodes->verifyCode($challenge->phoneNumber, $request->validated('code'), $challengeId, PhoneCodePurpose::AccountPhone)) {
            throw ValidationException::withMessages(['code' => __('auth.phone_login.invalid_code')]);
        }

        $this->challenges->forget($challengeId);

        if ($this->accountPhones->isTakenByAnotherUser($challenge->phoneNumber, $userId)) {
            throw ApiAuthException::phoneTaken();
        }

        // Teljes modell kell a mentéshez: az 'api.gates' által beállított user a
        // webes guarddal azonos forrásból jön, de a mentés előtt friss sort töltünk.
        $this->accountPhones->attach(User::query()->findOrFail($userId), $challenge->phoneNumber);

        return new StatusResource(['status' => 'phone_added', 'message' => __('account.phone_added')]);
    }

    /**
     * DELETE /api/v1/account/phone - a szám eltávolítása (GDPR: bármikor
     * törölhető). Szándékosan az SMS-belépés kapcsolójától függetlenül is
     * elérhető, mint a weben.
     *
     * @throws ApiAuthException
     */
    public function destroy(Request $request): Response
    {
        $user = User::query()->findOrFail($request->user()->id);

        if (! $this->accountPhones->canRemove($user)) {
            throw ApiAuthException::lastSignInMethod();
        }

        $this->accountPhones->remove($user);

        return response()->noContent();
    }

    /**
     * @throws ApiAuthException
     */
    private function sendOrFail(string $phoneNumber, string $challengeId): void
    {
        match ($this->phoneCodes->sendCode($phoneNumber, $challengeId, PhoneCodePurpose::AccountPhone)) {
            PhoneCodeSendStatus::Sent => null,
            PhoneCodeSendStatus::ResendWait => throw ApiAuthException::resendWait(
                $this->phoneCodes->resendSecondsRemaining($phoneNumber, $challengeId, PhoneCodePurpose::AccountPhone),
                'auth.phone_login.resend_wait',
            ),
            PhoneCodeSendStatus::DailyLimitReached => throw ApiAuthException::smsDailyLimit('account.phone_daily_limit'),
            PhoneCodeSendStatus::GloballyUnavailable => throw ApiAuthException::smsTemporarilyUnavailable(),
        };
    }

    private function challengeResponse(string $phoneNumber, string $challengeId): ChallengeResource
    {
        return new ChallengeResource([
            'challenge_id' => $challengeId,
            'resend_after' => $this->phoneCodes->resendSecondsRemaining($phoneNumber, $challengeId, PhoneCodePurpose::AccountPhone),
        ]);
    }
}
