<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IdentityConfirmationCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\ConfirmsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A password.confirm middleware oldala. Jelszavas usernél a Laravel
 * ConfirmsPasswords alapviselkedése (jelszó újra megadása). Jelszó nélküli
 * fióknál (social, belépő link, telefon) jelszó helyett egy emailben küldött
 * kódot kér - lásd App\Services\IdentityConfirmationCodeService. Mindkét
 * ág ugyanazt a session-jelzőt állítja (auth.password_confirmed_at), tehát
 * a middleware mögötti műveletek szempontjából egyenértékűek.
 */
class ConfirmPasswordController extends Controller
{
    use ConfirmsPasswords {
        confirm as confirmWithPassword;
    }

    /**
     * Where to redirect users when the intended url fails.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    public function __construct(private readonly IdentityConfirmationCodeService $confirmationCodes)
    {
        $this->middleware('auth');
    }

    /**
     * A trait szabálya kiegészítve a 'string'-gel és a 'bail'-lel: egy tömbként beküldött jelszó a
     * current_password szabályban TypeError-t (500-at) okozna (a 'bail' nélkül a 'string' bukása
     * után is lefutna).
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return ['password' => ['bail', 'required', 'string', 'current_password:web']];
    }

    public function showConfirmForm(Request $request): View
    {
        $user = $request->user();

        if (! $this->confirmationCodes->isAvailableFor($user)) {
            return view('auth.passwords.confirm');
        }

        return view('auth.passwords.confirm-code', [
            'codeSent' => $this->confirmationCodes->hasPendingCode($user),
            'lockoutSeconds' => $this->confirmationCodes->isLockedOut($user) ? $this->confirmationCodes->lockoutSecondsRemaining($user) : 0,
        ]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($this->confirmationCodes->isAvailableFor($user), 404);

        if (! $this->confirmationCodes->sendCode($user)) {
            return redirect()->route('password.confirm')->withErrors([
                'code' => __('auth.confirm_code.resend_wait', ['seconds' => $this->confirmationCodes->resendSecondsRemaining($user)]),
            ]);
        }

        return redirect()->route('password.confirm')->with('status', __('auth.confirm_code.sent', ['email' => $user->email]));
    }

    /**
     * Jelszavas usernél a "code" mező figyelmen kívül marad (a password
     * mezőt validálja a ConfirmsPasswords) - egy email-kód így a jelszót
     * nem tudja kiváltani.
     */
    public function confirm(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if (! $this->confirmationCodes->isAvailableFor($user)) {
            return $this->confirmWithPassword($request);
        }

        $validated = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if ($this->confirmationCodes->isLockedOut($user)) {
            return back()->withErrors(['code' => __('auth.confirm_code.locked', [
                'minutes' => (int) ceil($this->confirmationCodes->lockoutSecondsRemaining($user) / 60),
            ])]);
        }

        if (! $this->confirmationCodes->verifyCode($user, $validated['code'])) {
            return back()->withErrors(['code' => __('auth.confirm_code.invalid')]);
        }

        $this->resetPasswordConfirmationTimeout($request);

        return redirect()->intended($this->redirectPath());
    }
}
