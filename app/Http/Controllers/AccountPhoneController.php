<?php

namespace App\Http\Controllers;

use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Http\Requests\SendPhoneCodeRequest;
use App\Http\Requests\VerifyPhoneCodeRequest;
use App\Services\AccountPhoneService;
use App\Services\LegalComplianceService;
use App\Services\PhoneCodeService;
use App\Services\PhoneLoginService;
use App\Support\LoginMethods;
use App\Support\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Telefonszám hozzáadása a meglévő fiókhoz (SMS-kóddal igazolva), hogy a
 * user SMS-sel is be tudjon lépni - és eltávolítása (GDPR: a user bármikor
 * törölheti). Lásd App\Http\Controllers\Auth\PhoneLoginController.
 */
class AccountPhoneController extends Controller
{
    private const string SESSION_KEY = 'account_phone_number';

    public function __construct(
        private PhoneCodeService $phoneCodeService,
        private readonly LegalComplianceService $legalCompliance,
        private readonly PhoneLoginService $phoneLogin,
        private readonly AccountPhoneService $accountPhones,
    ) {}

    public function show(Request $request): View
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        $phoneNumber = $request->session()->get(self::SESSION_KEY);

        return view('account.phone', [
            'maskedPhone' => $phoneNumber ? PhoneNumber::mask($phoneNumber) : null,
        ]);
    }

    public function send(SendPhoneCodeRequest $request): RedirectResponse
    {
        // Érvénytelen vagy nem támogatott szám: ValidationException a 'phone' mezőn
        // (a keretrendszer visszairányít a hibával és a beírt értékkel).
        $phoneNumber = $this->phoneLogin->resolveNumber($request->input('phone'), $this->legalCompliance->getRequestCountry());

        // Hogy a szám egy másik fiókhoz tartozik-e, SZÁNDÉKOSAN csak a kód
        // ellenőrzése után derül ki (lásd verify()), a szám birtokosának:
        // itt elárulva bármelyik belépett user SMS nélkül végigpróbálhatná,
        // kinek van fiókja egy adott telefonszámmal.
        $request->session()->put(self::SESSION_KEY, $phoneNumber);

        return match ($this->phoneCodeService->sendCode($phoneNumber, $request->session(), PhoneCodePurpose::AccountPhone)) {
            PhoneCodeSendStatus::Sent => redirect()->route('account.phone.show')->with('status', __('auth.phone_login.sent')),
            PhoneCodeSendStatus::ResendWait => redirect()->route('account.phone.show')->withErrors([
                'code' => __('auth.phone_login.resend_wait', ['seconds' => $this->phoneCodeService->resendSecondsRemaining($phoneNumber, $request->session(), PhoneCodePurpose::AccountPhone)]),
            ]),
            PhoneCodeSendStatus::DailyLimitReached => redirect()->route('account.phone.show')->withErrors([
                'code' => __('account.phone_daily_limit'),
            ]),
            PhoneCodeSendStatus::GloballyUnavailable => redirect()->route('account.phone.show')->withErrors([
                'code' => __('auth.phone_login.temporarily_unavailable'),
            ]),
        };
    }

    public function verify(VerifyPhoneCodeRequest $request): RedirectResponse
    {
        $phoneNumber = $request->session()->get(self::SESSION_KEY);

        if ($phoneNumber === null) {
            return redirect()->route('account.phone.show');
        }

        $validated = $request->validated();

        if (! $this->phoneCodeService->verifyCode($phoneNumber, $validated['code'], $request->session(), PhoneCodePurpose::AccountPhone)) {
            return back()->withErrors(['code' => __('auth.phone_login.invalid_code')]);
        }

        $request->session()->forget(self::SESSION_KEY);

        if ($this->accountPhones->isTakenByAnotherUser($phoneNumber, Auth::id())) {
            return redirect()->route('account.phone.show')->withErrors(['phone' => __('auth.phone_login.phone_taken')]);
        }

        $this->accountPhones->attach(Auth::user(), $phoneNumber);

        return redirect()->route('account.edit')->with('success', __('account.phone_added'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('account.phone.show');
    }

    /**
     * Szándékosan a kapcsolótól függetlenül is elérhető: a user a már
     * megadott számát akkor is törölhesse, ha az SMS-es belépést közben
     * kikapcsolták.
     */
    public function destroy(): RedirectResponse
    {
        $user = Auth::user();

        if (! $this->accountPhones->canRemove($user)) {
            return redirect()->route('account.edit')->with('error', __('account.phone_remove_last_method'));
        }

        $this->accountPhones->remove($user);

        return redirect()->route('account.edit')->with('success', __('account.phone_removed'));
    }
}
