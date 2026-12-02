<?php

namespace App\Http\Controllers\Auth;

use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Rules\Turnstile;
use App\Support\AuditContext;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Foundation\Auth\ThrottlesLogins;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    // A ThrottlesLogins az AuthenticatesUsers::login()-ban már eleve
    // method_exists()-szel keresett trait - anélkül eddig semmilyen
    // lockout/rate limit nem védte a bejelentkezést egy brute-force
    // jelszó-próbálgatás ellen.
    use AuthenticatesUsers, ThrottlesLogins;

    /**
     * Where to redirect users after login.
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
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
        $this->middleware('bot-block')->only('login');
    }

    /**
     * Mint az AuthenticatesUsers trait attemptLogin()-ja, csak előtte jelzi
     * az audit naplónak a belépési módot (lásd App\Listeners\LogSuccessfulLogin).
     */
    protected function attemptLogin(Request $request): bool
    {
        app(AuditContext::class)->loggingInWith(LoginMethod::Password);

        return $this->guard()->attempt(
            $this->credentials($request), $request->boolean('remember')
        );
    }

    /**
     * Az AuthenticatesUsers trait alapból csak a username/password mezőket
     * validálja - a captcha ellenőrzést (lásd App\Rules\Turnstile, csendben
     * kikapcsolva amíg nincs Cloudflare kulcs beállítva) itt vesszük hozzá.
     */
    protected function validateLogin(Request $request): void
    {
        $request->validate([
            $this->username() => 'required|string|max:255',
            'password' => 'required|string',
            'cf-turnstile-response' => [new Turnstile],
        ]);
    }
}
