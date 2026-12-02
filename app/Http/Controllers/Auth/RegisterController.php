<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\Honeypot;
use App\Rules\Turnstile;
use App\Services\UserRegistrationService;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(private readonly UserRegistrationService $registration)
    {
        $this->middleware('guest');
        $this->middleware('bot-block')->only('register');
        // 5 próbálkozás/perc IP-nként - lásd docs a bot-védelemről. A
        // "throttle:max,decay" szintaxis nem igényel külön elnevezett
        // rate limitert.
        $this->middleware('throttle.light:5,1,register')->only('register');
    }

    /**
     * Get a validator for an incoming registration request.
     */
    protected function validator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        // Az alap mezők szabályai a mobil API-val közösek (lásd
        // UserRegistrationService::passwordRegistrationRules()); a captcha és
        // a honeypot csak a webes űrlapé (az API-n nincs Turnstile).
        $rules = $this->registration->passwordRegistrationRules(is_string($data['country_code'] ?? null) ? $data['country_code'] : '');
        $rules['cf-turnstile-response'] = [new Turnstile];
        $rules['website'] = [new Honeypot];

        return Validator::make($data, $rules, ['email.unique' => UserRegistrationService::emailTakenMessage()]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * A létrehozás (régió, jogi elfogadások, tranzakció) a mobil API-val közös:
     * lásd App\Services\UserRegistrationService::registerWithPassword().
     */
    protected function create(array $data): User
    {
        $user = $this->registration->registerWithPassword($data);

        // GA4 "sign_up" event jelzése (lásd resources/views/partials/ga-events.blade.php)
        // - a regisztráció után több átirányítás is jöhet (pl. az e-mail
        // megerősítése), tehát ez NEM flash (ami csak 1 további requestig
        // élne), hanem session()->pull()-lal olvasott, hogy a köztes
        // redirect(ek) ellenére is pontosan egyszer süljön el.
        session(['ga_sign_up' => true]);

        return $user;
    }
}
