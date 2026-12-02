<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\VerifiesEmails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Email Verification Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling email verification for any
    | user that recently registered with the application. Emails may also
    | be re-sent if the user didn't receive the original email message.
    |
    */

    use VerifiesEmails;

    /**
     * Where to redirect users after verification.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth')->except('verify');
        $this->middleware('signed')->only('verify');
        $this->middleware('throttle.light:6,1,email-verification-verify')->only('verify');
        $this->middleware('throttle.light:6,1,email-verification-resend')->only('resend');
    }

    /**
     * A megerősítő link csak abban a sessionben aktivál, amelyik a linkben
     * szereplő fiókkal van belépve: így a fiókot az aktiválja, aki a
     * regisztrációkor használt belépési módot (jelszó, telefonszám,
     * Google/Facebook) ÉS a postafiókot is birtokolja.
     *
     * Korábban a link bejelentkezés nélkül is aktivált. Ha valaki egy idegen
     * e-mail-címmel regisztrált (jelszóval, SMS-sel vagy e-mail nélküli
     * Facebookkal), a cím tulajdonosa egyetlen kattintással aktiválta a más
     * által létrehozott fiókot, és onnantól a Google/Facebook-belépése is
     * automatikusan ehhez a fiókhoz kötődött (lásd SocialLoginController::
     * handleSocialiteUser()), miközben a regisztráló a saját belépési
     * módjával továbbra is belépett.
     *
     * Kijelentkezve a belépés oldalára visz, és a belépés után (url.intended)
     * ide hozza vissza. Másik fiókkal belépve nem aktivál, és a belépett
     * fiókot sem váltja át. A hash-t a belépett fiók e-mail-címével vetjük
     * össze, ezért a linkben szereplő usert nem is töltjük be.
     */
    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'))->with('info', __('auth.verify_email.login_to_verify'));
        }

        if ((string) $request->route('id') !== (string) $user->getKey()) {
            return redirect($this->redirectPath())->with('error', __('auth.verify_email.wrong_account'));
        }

        if (! hash_equals((string) $request->route('hash'), sha1($user->getEmailForVerification()))) {
            throw new AuthorizationException;
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect($this->redirectPath())->with('success', __('auth.verify_email.verified'));
    }
}
