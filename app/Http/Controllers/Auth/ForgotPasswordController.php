<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\Turnstile;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('bot-block')->only('sendResetLinkEmail');
        // 5 próbálkozás/perc IP-nként - enélkül ez a végpont (email cím
        // létezésének "oracle"-jeként is) korlátlanul tömegesen próbálgatható
        // lett volna.
        $this->middleware('throttle.light:5,1,password-email')->only('sendResetLinkEmail');
    }

    /**
     * A trait alapból csak az emailt validálja - a captcha ellenőrzést
     * (lásd App\Rules\Turnstile, csendben kikapcsolva amíg nincs Cloudflare
     * kulcs beállítva) itt vesszük hozzá.
     */
    protected function validateEmail(Request $request): void
    {
        $request->validate([
            'email' => 'required|email',
            'cf-turnstile-response' => [new Turnstile],
        ]);
    }
}
