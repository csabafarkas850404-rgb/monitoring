<?php

namespace App\Http\Controllers\Auth;

use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Services\PasswordResetService;
use App\Services\UnverifiedAccountClaimService;
use App\Support\AuditContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords;

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * A visszaállító link (lásd App\Notifications\ResetPasswordQueued) a
     * user email címét titkosítva hordozza (encrypted_email) - ebből töltjük
     * ki előre a form email mezőjét. Hiányzó vagy hibás (pl. régi, még
     * titkosított cím nélküli, vagy APP_KEY-csere előtti) link esetén a mező
     * üres marad, a visszaállítás ugyanúgy működik.
     */
    public function showResetForm(Request $request): View
    {
        $email = null;

        if (is_string($request->query('encrypted_email'))) {
            try {
                $email = Crypt::decryptString($request->query('encrypted_email'));
            } catch (DecryptException) {
                $email = null;
            }
        }

        return view('auth.passwords.reset', [
            'token' => $request->route()->parameter('token'),
            'email' => $email,
        ]);
    }

    /**
     * Sikeres jelszó-visszaállítás: a közös lépéseket (aktiválatlan fiók
     * átvétele, jelszócsere, sessionök érvénytelenítése, értesítő email) a
     * mobil API-val közös PasswordResetService végzi, itt csak a webes
     * belépés marad. Az érvénytelenítés UTÁNI belépés miatt ez a session
     * marad meg.
     */
    protected function resetPassword($user, $password): void
    {
        $removedSignInMethods = app(PasswordResetService::class)->complete($user, $password);

        // A régi jelszó helyére úgyis az új kerül - arról nem kell szólni.
        if (array_diff($removedSignInMethods, ['password']) !== []) {
            session()->put(UnverifiedAccountClaimService::NOTICE_SESSION_KEY, __('auth.claim.sign_in_methods_removed'));
        }

        app(AuditContext::class)->loggingInWith(LoginMethod::PasswordReset);
        $this->guard()->login($user);
    }
}
