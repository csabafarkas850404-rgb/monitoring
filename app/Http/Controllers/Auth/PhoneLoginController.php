<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AbuseSignalKind;
use App\Enums\LoginMethod;
use App\Enums\PhoneCodePurpose;
use App\Enums\PhoneCodeSendStatus;
use App\Enums\PhoneLoginStatus;
use App\Http\Controllers\Auth\Concerns\CreatesRegisteredUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompletePhoneRegistrationRequest;
use App\Http\Requests\ResendPhoneLoginCodeRequest;
use App\Http\Requests\SendPhoneCodeRequest;
use App\Http\Requests\VerifyPhoneCodeRequest;
use App\Models\LegalCountry;
use App\Models\User;
use App\Services\AbuseSignalService;
use App\Services\LegalComplianceService;
use App\Services\PhoneCodeService;
use App\Services\PhoneLoginService;
use App\Support\AuditContext;
use App\Support\LoginMethods;
use App\Support\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Belépés/regisztráció telefonszámmal, SMS-kóddal - lásd config/login.php
 * 'sms', App\Services\PhoneCodeService.
 *
 * (1) telefonszám megadása -> SMS-kód, (2) kód beírása. Ha a számhoz már
 * tartozik fiók, belépünk; ha nem, a social loginhoz hasonlóan egy befejező
 * oldal (név, születési dátum, email, ország + jogi elfogadás) jön - az
 * igazolt szám addig csak a sessionben él, a DB-be csak a regisztráció
 * befejezésekor, a jogi elfogadással együtt kerül.
 *
 * GDPR: a számot csak a belépéshez használjuk, titkosítva tároljuk (lásd
 * App\Support\PhoneNumber), a fiók törlésekor törlődik, és az adatexportban
 * szerepel.
 */
class PhoneLoginController extends Controller
{
    use CreatesRegisteredUser;

    private const string SESSION_PHONE_KEY = 'phone_login_number';

    public const string SESSION_PENDING_KEY = 'phone_pending_registration';

    public function __construct(
        private PhoneCodeService $phoneCodeService,
        private readonly LegalComplianceService $legalCompliance,
        private readonly PhoneLoginService $phoneLogin,
    ) {}

    public function show(Request $request): View
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        $phoneNumber = $request->session()->get(self::SESSION_PHONE_KEY);

        return view('auth.login-phone', [
            'maskedPhone' => $phoneNumber ? PhoneNumber::mask($phoneNumber) : null,
            'resendSeconds' => $phoneNumber ? $this->phoneCodeService->resendSecondsRemaining($phoneNumber, $request->session(), PhoneCodePurpose::Login) : 0,
        ]);
    }

    public function send(SendPhoneCodeRequest $request): RedirectResponse
    {
        // Érvénytelen vagy nem támogatott szám: ValidationException a 'phone' mezőn
        // (a keretrendszer visszairányít a hibával és a beírt értékkel).
        $phoneNumber = $this->phoneLogin->resolveNumber($request->input('phone'), $this->legalCompliance->getRequestCountry());

        $request->session()->put(self::SESSION_PHONE_KEY, $phoneNumber);

        return $this->sendCodeAndRedirect($request, $phoneNumber);
    }

    /**
     * Újraküldés a sessionben lévő számra (a kód-lépésen a szám már nem
     * szerkeszthető, csak maszkolva látszik). Ez is captchát kér: minden
     * kiküldött SMS egy captcha-megoldásba kerül.
     */
    public function resend(ResendPhoneLoginCodeRequest $request): RedirectResponse
    {

        $phoneNumber = $request->session()->get(self::SESSION_PHONE_KEY);

        if ($phoneNumber === null) {
            return redirect()->route('login.phone');
        }

        return $this->sendCodeAndRedirect($request, $phoneNumber);
    }

    public function verify(VerifyPhoneCodeRequest $request): RedirectResponse
    {
        $phoneNumber = $request->session()->get(self::SESSION_PHONE_KEY);

        if ($phoneNumber === null) {
            return redirect()->route('login.phone');
        }

        $validated = $request->validated();

        if (! $this->phoneCodeService->verifyCode($phoneNumber, $validated['code'], $request->session(), PhoneCodePurpose::Login)) {
            return back()->withErrors(['code' => __('auth.phone_login.invalid_code')]);
        }

        $request->session()->forget(self::SESSION_PHONE_KEY);

        $outcome = $this->phoneLogin->handleVerifiedNumber($phoneNumber);

        if ($outcome->status === PhoneLoginStatus::SignedIn) {
            app(AuditContext::class)->loggingInWith(LoginMethod::Sms);
            Auth::login($outcome->user, $request->boolean('remember'));
            $request->session()->regenerate();

            return redirect()->intended('/home');
        }

        // A fiók számát régóta nem igazolta senki (lásd PhoneLoginStepUpService):
        // az SMS-kód mellé a fiók e-mail-címére küldött belépő link is kell.
        if ($outcome->status === PhoneLoginStatus::EmailConfirmationSent) {
            return redirect()->route('login.phone')->with('status', __('auth.phone_login.reconfirm_by_email'));
        }

        if ($outcome->status === PhoneLoginStatus::EmailConfirmationUnavailable) {
            return redirect()->route('login.phone')->withErrors(['phone' => __('auth.phone_login.reconfirm_unavailable')]);
        }

        $request->session()->regenerate();
        // A kód-lépés "maradjak bejelentkezve" választása a regisztráció
        // befejezéséig megmarad (lásd completeRegistration()).
        $request->session()->put(self::SESSION_PENDING_KEY, ['phone' => $phoneNumber, 'remember' => $request->boolean('remember')]);

        return redirect()->route('phone.complete');
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_PHONE_KEY);

        return redirect()->route('login.phone');
    }

    public function showComplete(Request $request): View|RedirectResponse
    {
        abort_unless(LoginMethods::isEnabled('sms'), 404);

        $pending = $request->session()->get(self::SESSION_PENDING_KEY);

        if (! $pending) {
            return redirect()->route('login.phone');
        }

        return view('auth.phone-complete', [
            'maskedPhone' => PhoneNumber::mask($pending['phone']),
            'countryCodes' => LegalCountry::getCountryCodes(),
            'selectedCountryCode' => $this->legalCompliance->getSelectedCountry(),
        ]);
    }

    public function completeRegistration(CompletePhoneRegistrationRequest $request): RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION_PENDING_KEY);

        if (! $pending) {
            return redirect()->route('login.phone');
        }

        $data = $request->validated();

        // A kód ellenőrzése óta más is regisztrálhatott ugyanezzel a számmal.
        if (User::findByPhone($pending['phone'])) {
            $request->session()->forget(self::SESSION_PENDING_KEY);

            return redirect()->route('login.phone')->withErrors(['phone' => __('auth.phone_login.phone_taken')]);
        }

        // Tiltott fiók telefonszámával regisztráló új fiók korlátozott lesz
        // (admin dönt) - lásd AbuseSignalService. A userrel egy tranzakcióban
        // (lásd CreatesRegisteredUser): korábban, ha ez a lépés elhasalt, a
        // fiók korlátozás nélkül megmaradt, és SMS-sel be lehetett lépni.
        $user = $this->createRegisteredUser(
            $data,
            $data['email'],
            false,
            $pending['phone'],
            function (User $user) use ($pending): void {
                app(AbuseSignalService::class)->recordAndEnforce($user, AbuseSignalKind::Phone, $pending['phone']);
            },
        );

        // A beírt e-mail-cím megerősítő levelét a Registered esemény küldi
        // (lásd CreatesRegisteredUser). Az auditban regisztrációként, a
        // belépés módjával ('sms') jelölve.
        $request->session()->forget(self::SESSION_PENDING_KEY);
        app(AuditContext::class)->loggingInWith(LoginMethod::Registration, 'sms');
        Auth::login($user, (bool) ($pending['remember'] ?? false));

        return redirect('/home');
    }

    private function sendCodeAndRedirect(Request $request, string $phoneNumber): RedirectResponse
    {
        return match ($this->phoneCodeService->sendCode($phoneNumber, $request->session(), PhoneCodePurpose::Login)) {
            PhoneCodeSendStatus::Sent => redirect()->route('login.phone')->with('status', __('auth.phone_login.sent')),
            PhoneCodeSendStatus::ResendWait => redirect()->route('login.phone')->withErrors([
                'code' => __('auth.phone_login.resend_wait', ['seconds' => $this->phoneCodeService->resendSecondsRemaining($phoneNumber, $request->session(), PhoneCodePurpose::Login)]),
            ]),
            PhoneCodeSendStatus::DailyLimitReached => redirect()->route('login.phone')->withErrors([
                'code' => __('auth.phone_login.daily_limit'),
            ]),
            PhoneCodeSendStatus::GloballyUnavailable => redirect()->route('login.phone')->withErrors([
                'code' => __('auth.phone_login.temporarily_unavailable'),
            ]),
        };
    }
}
