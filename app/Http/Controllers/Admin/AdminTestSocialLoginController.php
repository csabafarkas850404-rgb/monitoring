<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\SocialLoginController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Social login callback szimulátor: ugyanazt a fiók-összekötési/regisztrációs
 * logikát futtatja le (lásd SocialLoginController::handleSocialiteUser()),
 * mint amit egy valódi Google/Facebook visszairányítás váltana ki - kézzel
 * megadott provider-adatokkal, a valódi OAuth handshake megkerülésével.
 *
 * Csak nem-production környezetben érhető el (route-szintű 'non-production'
 * middleware, lásd App\Http\Middleware\EnsureNotProduction):
 * mivel a "sikeres" szimuláció ténylegesen bejelentkeztet a megadott
 * provider_user_id-hoz/email-hez tartozó (vagy éppen újonnan létrejövő)
 * fiókkal, éles környezetben ez admin általi fiók-átvételi vektor lenne.
 */
class AdminTestSocialLoginController extends Controller
{
    private const PROVIDERS = ['google', 'facebook'];

    public function index(): Response
    {
        $view = view('admin.test.social-login', [
            'providers' => self::PROVIDERS,
            // A provider felhasználó-azonosító az elsődleges kulcs, ami
            // alapján handleSocialiteUser() beazonosít egy már összekötött
            // fiókot - lásd az id_help szöveget. Ha admin újra és újra
            // ugyanazt az azonosítót adná meg (pl. mindig "123456"), a MÁSODIK
            // "Sikeres" teszt már a korábban létrehozott social_account-hoz
            // tartozó felhasználóval jelentkeztetne be, a most beírt emailt
            // figyelmen kívül hagyva - ezért kap alapértelmezésben minden
            // oldalbetöltéskor egy friss, egyedi javasolt értéket.
            'suggestedProviderUserId' => 'test-'.Str::random(10),
        ]);

        // Explicit no-store, hogy egy esetleges böngésző-cache miatt admin
        // biztosan ne egy korábbi (régi szöveg / újrahasznált azonosító)
        // változatot lásson vissza-navigáláskor.
        return response($view)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function simulateSuccess(Request $request, SocialLoginController $socialLoginController): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:'.implode(',', self::PROVIDERS)],
            'provider_user_id' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'email_verified' => ['nullable', 'boolean'],
        ]);

        // Csak id + email - a providertől ténylegesen sem kérünk sem nevet,
        // sem profilképet (lásd SocialLoginController::redirect()), a
        // szimulátor ezt tükrözi vissza.
        $socialiteUser = SocialiteUser::fake([
            'id' => $data['provider_user_id'],
            'nickname' => null,
            'name' => null,
            'email' => $data['email'] ?? null,
            'avatar' => null,
            'email_verified' => (bool) ($data['email_verified'] ?? false),
        ]);

        $response = $socialLoginController->handleSocialiteUser($data['provider'], $socialiteUser);

        // Ha az eredmény az ÚJ user regisztrációs ága (nincs Auth::login(),
        // a folytatás a /register/social/complete oldalon lenne), az a route
        // a SocialLoginController::__construct()-beli 'guest' middleware
        // mögött van - egy még mindig bejelentkezve maradt admint onnan a
        // middleware azonnal a /home-ra irányítaná vissza, MIELŐTT a valódi
        // showComplete()/completeRegistration() logika lefutna (ezért tűnt
        // úgy, mintha a "Sikeres" gomb semmit nem csinálna). Kijelentkeztetjük
        // hát itt az admint, hogy a redirectet valódi vendégként kövesse
        // tovább - pontosan úgy, ahogy egy tényleges új Google/Facebook
        // usernél történne. A Session::forget() nélküli Auth::logout() a
        // handleSocialiteUser() által épp az imént eltárolt pending
        // regisztrációs adatot (social_pending_registration) NEM törli.
        // Ugyanígy a Facebook-összekötés belépő linkes megerősítésénél (a
        // /login/link oldal is csak vendégnek szól), ahol a sessionben a
        // várakozó összekötés marad meg.
        if (in_array($response->getTargetUrl(), [route('social.complete'), route('login.link')], true)) {
            Auth::logout();
        }

        return $response;
    }

    public function simulateFailure(Request $request, SocialLoginController $socialLoginController): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:'.implode(',', self::PROVIDERS)],
        ]);

        return $socialLoginController->socialLoginFailed(
            $data['provider'],
            new \RuntimeException('Admin teszt: sikertelen hitelesítés szimulálva.')
        );
    }
}
