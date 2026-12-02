<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmTotpRequest;
use App\Http\Requests\VerifyMfaChallengeRequest;
use App\Services\MfaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Az admin kétlépcsős azonosítás oldalai - a második faktor igazolása
 * (challenge), az email-kód küldése, valamint a Google Authenticator (TOTP)
 * beállítása/kikapcsolása. Lásd App\Services\MfaService,
 * App\Http\Middleware\EnsureMfaVerified.
 */
class MfaController extends Controller
{
    public function __construct(private readonly MfaService $mfa) {}

    public function challenge(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $this->mfa->isRequiredFor($user) || $this->mfa->isVerified($user)) {
            return redirect()->intended(route('home'));
        }

        if ($this->mfa->mustEnrollTotp($user)) {
            return redirect()->route('mfa.totp.show');
        }

        $methods = array_values(array_filter(
            $this->mfa->allowedMethods(),
            fn (string $method) => $method === 'email' || $this->mfa->hasTotp($user),
        ));

        return view('auth.mfa.challenge', [
            'methods' => $methods,
            'activeMethod' => in_array($request->query('method'), $methods, true) ? $request->query('method') : $methods[0],
            'emailCodeSent' => $this->mfa->emailResendSecondsRemaining($user) > 0,
            'lockoutSeconds' => $this->mfa->isLockedOut($user) ? $this->mfa->lockoutSecondsRemaining($user) : 0,
        ]);
    }

    public function sendEmailCode(Request $request): RedirectResponse
    {
        abort_unless($this->mfa->isMethodAllowed('email'), 404);

        $user = $request->user();

        if (! $this->mfa->sendEmailCode($user)) {
            return redirect()->route('mfa.challenge', ['method' => 'email'])
                ->withErrors(['code' => __('mfa.resend_wait', ['seconds' => $this->mfa->emailResendSecondsRemaining($user)])]);
        }

        return redirect()->route('mfa.challenge', ['method' => 'email'])
            ->with('success', __('mfa.email_sent', ['email' => $user->email]));
    }

    public function verify(VerifyMfaChallengeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = $request->user();

        if ($this->mfa->isLockedOut($user)) {
            return back()->withErrors(['code' => __('mfa.locked', ['minutes' => (int) ceil($this->mfa->lockoutSecondsRemaining($user) / 60)])]);
        }

        $valid = $validated['method'] === 'email'
            ? $this->mfa->verifyEmailCode($user, $validated['code'])
            : $this->mfa->verifyTotp($user, $validated['code']);

        if (! $valid) {
            return redirect()->route('mfa.challenge', ['method' => $validated['method']])
                ->withErrors(['code' => __('mfa.invalid_code')]);
        }

        $this->mfa->markVerified($user, $validated['method']);

        return redirect()->intended(route('home'));
    }

    /**
     * A Google Authenticator beállítása / állapota. Beállítani csak már
     * igazolt sessionből lehet - kivéve, ha a TOTP az egyetlen engedélyezett
     * mód és még nincs beállítva (ilyenkor ez maga a második lépés).
     */
    public function showTotp(Request $request): View|RedirectResponse
    {
        abort_unless($this->mfa->isMethodAllowed('totp'), 404);

        $user = $request->user();
        $canManage = $this->mfa->isVerified($user) || $this->mfa->mustEnrollTotp($user) || ! $this->mfa->isRequiredFor($user);

        if (! $canManage) {
            return redirect()->guest(route('mfa.challenge'));
        }

        $enrolled = $this->mfa->hasTotp($user);
        $secret = $enrolled ? null : $this->mfa->pendingTotpSecret();

        return view('auth.mfa.totp', [
            'enrolled' => $enrolled,
            'secret' => $secret,
            'qrCode' => $secret ? QrCode::format('svg')->size(200)->margin(1)->generate($this->mfa->totpProvisioningUri($user, $secret)) : null,
            'canDisable' => $enrolled && $this->mfa->isMethodAllowed('email'),
        ]);
    }

    public function confirmTotp(ConfirmTotpRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        if (! ($this->mfa->isVerified($user) || $this->mfa->mustEnrollTotp($user) || ! $this->mfa->isRequiredFor($user))) {
            return redirect()->guest(route('mfa.challenge'));
        }

        if ($this->mfa->isLockedOut($user)) {
            return back()->withErrors(['code' => __('mfa.locked', ['minutes' => (int) ceil($this->mfa->lockoutSecondsRemaining($user) / 60)])]);
        }

        if (! $this->mfa->confirmTotp($user, $validated['code'])) {
            return back()->withErrors(['code' => __('mfa.invalid_code')]);
        }

        if ($this->mfa->isRequiredFor($user) && ! $this->mfa->isVerified($user)) {
            $this->mfa->markVerified($user, 'totp');

            return redirect()->intended(route('home'))->with('success', __('mfa.totp_enabled'));
        }

        return redirect()->route('mfa.totp.show')->with('success', __('mfa.totp_enabled'));
    }

    /**
     * Kikapcsolni csak akkor lehet, ha az email mód tartalékként
     * engedélyezett - különben a következő belépésnél úgyis újra be kellene
     * állítani. A route a password.confirm middleware mögött van (lásd
     * routes/web.php): egy ellopott, már MFA-igazolt session se tudja jelszó
     * nélkül a gyengébb, email-kódos módra visszaléptetni a fiókot.
     */
    public function destroyTotp(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($this->mfa->isMethodAllowed('email') && $this->mfa->hasTotp($user), 404);

        if ($this->mfa->isRequiredFor($user) && ! $this->mfa->isVerified($user)) {
            return redirect()->guest(route('mfa.challenge'));
        }

        $this->mfa->disableTotp($user);

        return redirect()->route('mfa.totp.show')->with('success', __('mfa.totp_disabled'));
    }
}
