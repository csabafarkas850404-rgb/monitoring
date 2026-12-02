<?php

namespace App\Http\Controllers\Auth;

use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendLoginLinkRequest;
use App\Services\LoginLinkService;
use App\Services\PendingSocialLinkService;
use App\Services\PhoneLoginStepUpService;
use App\Services\UnverifiedAccountClaimService;
use App\Support\AuditContext;
use App\Support\LoginMethods;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Belépés egyszer használatos, emailben kapott linkkel - lásd
 * App\Services\LoginLinkService, config/login.php.
 *
 * A linkre kattintva NEM lépünk be azonnal (GET), hanem egy megerősítő
 * oldal jön egy "Belépés" gombbal (POST): egyes levelezők (pl. Outlook Safe
 * Links) biztonsági okból automatikusan megnyitják a levelekben lévő
 * linkeket - egy azonnal beléptető GET link így felhasználódna, mielőtt a
 * user rákattint.
 *
 * A link elküldéséről szóló visszajelzés szándékosan ugyanaz, akár létezik
 * fiók az adott címmel, akár nem. A sikeres linkes belépés igazolja az
 * email cím feletti kontrollt, ezért a még nem aktivált fiókot aktiválja
 * is - átvételként, a fiók többi belépési módjának törlésével (lásd
 * App\Services\UnverifiedAccountClaimService). Admin usernél utána
 * ugyanúgy jön az MFA (lásd App\Http\Middleware\EnsureMfaVerified).
 */
class LoginLinkController extends Controller
{
    /**
     * A "nézd meg a postafiókodat" lépés címe - a SocialLoginController is
     * beállítja, amikor a Facebook-összekötés megerősítéséhez küld linket.
     */
    public const string SESSION_KEY = 'login_link_email';

    public function __construct(
        private LoginLinkService $loginLinkService,
        private UnverifiedAccountClaimService $unverifiedAccountClaims,
        private PendingSocialLinkService $pendingSocialLinks,
        private PhoneLoginStepUpService $phoneLoginStepUp,
    ) {}

    public function show(Request $request): View
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

        $email = $request->session()->get(self::SESSION_KEY);

        return view('auth.login-link', [
            'email' => $email,
            'resendSeconds' => $email ? $this->loginLinkService->resendSecondsRemaining($email) : 0,
        ]);
    }

    public function send(SendLoginLinkRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $request->session()->put(self::SESSION_KEY, $validated['email']);

        if (! $this->loginLinkService->sendLink($validated['email'])) {
            return redirect()->route('login.link')->withErrors([
                'email' => __('auth.login_link.resend_wait', ['seconds' => $this->loginLinkService->resendSecondsRemaining($validated['email'])]),
            ]);
        }

        return redirect()->route('login.link')->with('status', __('auth.login_link.sent'));
    }

    /**
     * Újraküldés a sessionben lévő címre.
     */
    public function resend(Request $request): RedirectResponse
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

        $email = $request->session()->get(self::SESSION_KEY);

        if ($email === null) {
            return redirect()->route('login.link');
        }

        if (! $this->loginLinkService->sendLink($email)) {
            return redirect()->route('login.link')->withErrors([
                'email' => __('auth.login_link.resend_wait', ['seconds' => $this->loginLinkService->resendSecondsRemaining($email)]),
            ]);
        }

        return redirect()->route('login.link')->with('status', __('auth.login_link.sent'));
    }

    public function confirm(string $token): View
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

        return view('auth.login-link-confirm', [
            'token' => $token,
            'user' => $this->loginLinkService->findUser($token),
        ]);
    }

    public function consume(Request $request, string $token): RedirectResponse
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

        $user = $this->loginLinkService->consume($token);

        if ($user === null) {
            return redirect()->route('login.link.confirm', ['token' => $token]);
        }

        // Az SMS-es belépés e-mailes megerősítése (lásd PhoneLoginStepUpService):
        // ez a session a fiók számát és a címét is igazolta, tehát nem idegen
        // veszi át a fiókot - aktiválatlan címnél nem átvétel, csak aktiválás.
        $confirmedPhoneLogin = $this->phoneLoginStepUp->completeFor($user);

        if ($confirmedPhoneLogin && ! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $removedSignInMethods = $user->hasVerifiedEmail()
            ? []
            : $this->unverifiedAccountClaims->claim($user, LoginMethod::EmailLink);

        app(AuditContext::class)->loggingInWith(LoginMethod::EmailLink);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->forget(self::SESSION_KEY);

        if ($removedSignInMethods !== []) {
            $request->session()->put(UnverifiedAccountClaimService::NOTICE_SESSION_KEY, __('auth.claim.sign_in_methods_removed'));
        }

        // A Facebook-belépéssel indított, belépő linkkel megerősítendő
        // összekötés (lásd PendingSocialLinkService) - az átvétel UTÁN, hogy
        // az a most összekötött fiókot már ne törölje.
        if ($linkedProvider = $this->pendingSocialLinks->completeFor($user)) {
            return redirect()->intended('/home')->with('success', __('account.social_connected', [
                'provider' => __('account.sign_in_method_'.$linkedProvider),
            ]));
        }

        return redirect()->intended('/home');
    }

    /**
     * Vissza az első lépéshez (másik email cím megadása).
     */
    public function reset(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login.link');
    }
}
