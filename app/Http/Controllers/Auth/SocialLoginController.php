<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AbuseSignalKind;
use App\Enums\LoginMethod;
use App\Exceptions\SocialAccountLinkException;
use App\Http\Controllers\Auth\Concerns\CreatesRegisteredUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompleteSocialRegistrationRequest;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\LegalCountry;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use App\Services\LegalComplianceService;
use App\Services\LoginLinkService;
use App\Services\PendingSocialLinkService;
use App\Services\SocialAccountLinkService;
use App\Services\UnverifiedAccountClaimService;
use App\Support\AuditContext;
use App\Support\LoginMethods;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;

class SocialLoginController extends Controller
{
    use CreatesRegisteredUser, DispatchesAuthAudit;

    /**
     * A Socialite-tól kapott, de még nem véglegesített (ország + jogi
     * elfogadás hiányzik) regisztráció ideiglenes tárolási kulcsa a
     * sessionben. Szándékosan NEM a kliensnek visszaküldött hidden mezőkben
     * utazik (pl. provider_user_id), hogy ne lehessen meghamisítani.
     */
    public const SESSION_KEY = 'social_pending_registration';

    /**
     * A Fiók oldalról indított összekötés jelzése a sessionben (provider +
     * a belépett user azonosítója): a callback ebből tudja, hogy a visszatérő
     * Google/Facebook-fiókot a belépett userhez kell kötni (lásd connect()).
     */
    private const LINK_SESSION_KEY = 'social_link_intent';

    public function __construct(
        private readonly LegalComplianceService $legalCompliance,
        private readonly UnverifiedAccountClaimService $unverifiedAccountClaims,
    ) {}

    public function redirect(string $provider): RedirectResponse
    {
        abort_unless($this->providerEnabled($provider), 404);

        return $this->providerRedirect($provider);
    }

    /**
     * A Fiók oldal "összekötés" gombja: ugyanaz az OAuth-kör, mint a
     * belépésnél, ugyanazzal a callback URL-lel (a provider-konzolon nincs
     * külön beállítás) - a sessionben jelölve, hogy a visszatérő fiókot a
     * belépett userhez kell kötni. A route friss megerősítést kér
     * (password.confirm), mint minden belépési mód hozzáadása.
     */
    public function connect(string $provider): RedirectResponse
    {
        abort_unless($this->providerEnabled($provider), 404);

        Session::put(self::LINK_SESSION_KEY, ['provider' => $provider, 'user_id' => Auth::id()]);

        return $this->providerRedirect($provider);
    }

    private function providerRedirect(string $provider): RedirectResponse
    {
        $driver = Socialite::driver($provider);

        // Szándékosan csak a fiók azonosításához (id) és az emailhez kérünk
        // engedélyt - névre/profilképre az alkalmazásnak nincs szüksége,
        // lásd handleSocialiteUser(), ami ezekkel nem is számol.
        match ($provider) {
            'google' => $driver->setScopes(['openid', 'email']),
            'facebook' => $driver->fields(['id', 'email']),
            // Az Apple scope-jai a providerben vannak (csak email).
            default => null,
        };

        return $driver->redirect();
    }

    public function callback(string $provider): RedirectResponse
    {
        abort_unless($this->providerEnabled($provider), 404);

        // A callback vendégnek és belépett usernek is szól. Belépett usernél
        // csak a saját, Fiók oldalról indított összekötése folytatható; minden
        // más (pl. egy közben, másik fülön belépett user belépési OAuth-köre)
        // a főoldalra visz, ahogy korábban a guest middleware.
        if (Auth::check()) {
            if (Session::pull(self::LINK_SESSION_KEY) !== ['provider' => $provider, 'user_id' => Auth::id()]) {
                return redirect('/home');
            }

            try {
                $socialiteUser = Socialite::driver($provider)->user();
            } catch (\Throwable $e) {
                Log::warning('Social fiók összekötése sikertelen', ['provider' => $provider, 'exception' => $e->getMessage()]);

                return redirect()->route('account.edit')->with('error', __('account.social_connect_failed'));
            }

            return $this->linkToCurrentUser($provider, $socialiteUser);
        }

        try {
            $socialiteUser = Socialite::driver($provider)->user();
        } catch (\Throwable $e) {
            return $this->socialLoginFailed($provider, $e);
        }

        return $this->handleSocialiteUser($provider, $socialiteUser);
    }

    /**
     * Kiszervezve, hogy az admin/test/social-login szimulátor (lásd
     * AdminTestSocialLoginController) is meg tudja hívni kézzel épített
     * SocialiteUserContract-tal, a valódi Socialite::driver()->user()
     * hívás (és így a guest middleware / OAuth handshake) megkerülésével.
     */
    public function socialLoginFailed(string $provider, \Throwable $e): RedirectResponse
    {
        Log::warning('Social login sikertelen', ['provider' => $provider, 'exception' => $e->getMessage()]);

        // A hibaüzenet (OAuth válasz) szándékosan nem kerül az audit naplóba,
        // csak a log-ba - tokent/kódot is tartalmazhat.
        $this->dispatchAuthAudit(
            auditableType: 'AuthEvent',
            auditableId: 'social:'.$provider,
            event: 'social_login_failed',
            userId: null,
            ipAddress: request()->ip(),
        );

        return redirect()->route('login')->withErrors([
            'social' => __('auth.social.login_failed'),
        ]);
    }

    public function handleSocialiteUser(string $provider, SocialiteUserContract $socialiteUser): RedirectResponse
    {
        $existingAccount = SocialAccount::where('provider', $provider)
            ->where('provider_user_id', $socialiteUser->getId())
            ->first();

        if ($existingAccount) {
            // Az Apple minden belépéskor új refresh tokent ad: a legutóbbit tároljuk
            // (fiókmegszüntetéskor ezt kell visszavonni).
            $existingAccount->update(array_filter(
                Arr::only($this->refreshTokenAttributes($provider, $socialiteUser), ['refresh_token', 'refresh_token_client_id']),
                filled(...),
            ));

            app(AuditContext::class)->loggingInWith(LoginMethod::Social, $provider);
            Auth::login($existingAccount->user, true);

            return redirect()->intended('/home');
        }

        $email = $socialiteUser->getEmail();
        $emailVerified = $email && $this->emailIsVerifiedByProvider($provider, $socialiteUser);
        $existingUser = $email ? User::where('email', $email)->first() : null;

        // A provider igazolta, hogy a cím a belépőé: a meglévő fiókhoz kötjük
        // (Facebooknál csak a cím tulajdonosának belépő linkes megerősítése
        // után, lásd providerEmailMatchLinksAutomatically()).
        // Aktiválatlan fióknál ez átvétel (lásd UnverifiedAccountClaimService):
        // a fiókot bárki létrehozhatta egy idegen címre a saját jelszavával,
        // telefonszámával vagy e-mail nélküli Facebookjával, ezért ezek a
        // belépési módok törlődnek, mielőtt a cím tulajdonosa belépne.
        if ($existingUser && $emailVerified) {
            if (! $this->providerEmailMatchLinksAutomatically($provider)) {
                return $this->confirmLinkByEmail($provider, $socialiteUser, $existingUser);
            }

            $removedSignInMethods = $existingUser->hasVerifiedEmail()
                ? []
                : $this->unverifiedAccountClaims->claim($existingUser, LoginMethod::Social);

            try {
                $existingUser->socialAccounts()->create([
                    'provider' => $provider,
                    'provider_user_id' => $socialiteUser->getId(),
                    ...$this->refreshTokenAttributes($provider, $socialiteUser),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Dupla callback: ha a kötés közben már ennek a usernek jött létre, folytatjuk a belépést,
                // ha másé (vagy ennek a usernek másik azonosítóval), nem lépünk be.
                $ownedByUser = SocialAccount::where('provider', $provider)
                    ->where('provider_user_id', $socialiteUser->getId())
                    ->where('user_id', $existingUser->id)
                    ->exists();

                if (! $ownedByUser) {
                    return redirect()->route('login')->withErrors(['social' => __('auth.social.login_failed')]);
                }
            }

            app(AuditContext::class)->loggingInWith(LoginMethod::Social, $provider);
            Auth::login($existingUser, true);

            if ($removedSignInMethods !== []) {
                Session::put(UnverifiedAccountClaimService::NOTICE_SESSION_KEY, __('auth.claim.sign_in_methods_removed'));
            }

            return redirect()->intended('/home');
        }

        // A regisztrációs űrlap ezekben az esetekben úgyis hibával zárulna
        // (lásd completeRegistration()) - már itt szólunk, mielőtt a user
        // kitöltené. Foglalt cím, amit a provider nem igazolt: nem köthetjük
        // hozzá, mert nem tudjuk, hogy a belépőé-e.
        if ($existingUser) {
            return redirect()->route('login')->withErrors(['social' => __('auth.social.email_exists')]);
        }

        if ($email && app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Email, $email)) {
            return redirect()->route('login')->withErrors(['social' => __('auth.email_not_allowed')]);
        }

        // A providertől szándékosan csak az azonosítót (id) és az emailt
        // kérjük (lásd redirect()) - nevet/profilképet nem, a usernek a
        // completeRegistration()-ban úgyis magának kell megadnia a nevét.
        Session::put(self::SESSION_KEY, [
            'provider' => $provider,
            'provider_user_id' => $socialiteUser->getId(),
            'email' => $email,
            'email_verified' => $emailVerified,
            // Az Apple refresh tokenje titkosítva utazik a sessionben (lásd
            // refreshTokenAttributes()).
            ...Arr::only($this->refreshTokenAttributes($provider, $socialiteUser, encryptForSession: true), ['refresh_token', 'refresh_token_client_id']),
        ]);

        return redirect()->route('social.complete');
    }

    public function showComplete(): View|RedirectResponse
    {
        $pending = Session::get(self::SESSION_KEY);

        if (! $pending) {
            return redirect()->route('register');
        }

        // Mint a telefonos regisztrációnál: a közben kikapcsolt provider
        // függő regisztrációja sem fejezhető be.
        abort_unless($this->providerEnabled($pending['provider']), 404);

        return view('auth.social-complete', [
            'pending' => $pending,
            'countryCodes' => LegalCountry::getCountryCodes(),
            'selectedCountryCode' => $this->legalCompliance->getSelectedCountry(),
        ]);
    }

    public function completeRegistration(CompleteSocialRegistrationRequest $request): RedirectResponse
    {
        $pending = Session::get(self::SESSION_KEY);

        if (! $pending) {
            return redirect()->route('register');
        }

        abort_unless($this->providerEnabled($pending['provider']), 404);

        $data = $request->validated();

        $email = $pending['email'] ?: $data['email'];

        // Ha a Socialite adott emailt ($pending['email']), a validáció NEM futtatott
        // 'unique:users' szabályt (a CompleteSocialRegistrationRequest csak a
        // hiányzó-email ágon veszi fel) - ez az EGYETLEN hely, ahol leellenőrizzük, hogy
        // időközben más nem regisztrált-e ugyanezzel az emaillel a pending
        // session létrejötte óta, mielőtt usert hoznánk létre.
        //
        // Ha viszont a user saját maga írta be az emailt (nincs
        // $pending['email']), a request 'unique:users' szabálya
        // MÁR lekérdezte ugyanezt az emailt - itt megismételni felesleges,
        // duplikált "WHERE email = ?" lenne ugyanabban a requestben.
        if ($pending['email'] && User::where('email', $email)->exists()) {
            return back()->withErrors([
                'email' => __('auth.social.email_exists'),
            ])->withInput();
        }

        if ($pending['email'] && app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Email, $email)) {
            return back()->withErrors([
                'email' => __('auth.email_not_allowed'),
            ])->withInput();
        }

        // A social kötés a userrel egy tranzakcióban jön létre (lásd
        // CreatesRegisteredUser): ha elhasal (pl. egy párhuzamos, dupla
        // beküldés már összekötötte ezt a provider-fiókot), nem marad
        // belépési mód nélküli fiók.
        $user = $this->createRegisteredUser(
            $data,
            $email,
            (bool) $pending['email_verified'],
            completeRegistration: function (User $user) use ($pending): void {
                $user->socialAccounts()->create([
                    'provider' => $pending['provider'],
                    'provider_user_id' => $pending['provider_user_id'],
                    'refresh_token' => isset($pending['refresh_token']) ? Crypt::decryptString($pending['refresh_token']) : null,
                    'refresh_token_client_id' => $pending['refresh_token_client_id'] ?? null,
                ]);
            },
        );

        // Ha a provider nem igazolta a címet (vagy a user kézzel adta meg), a
        // megerősítő levelet a Registered esemény küldi (lásd
        // CreatesRegisteredUser). Az auditban regisztrációként, a providerrel
        // jelölve. A "maradjak bejelentkezve" itt (és a social belépésnél)
        // mindig be van kapcsolva: a social gombok mellett nincs ilyen választás.
        Session::forget(self::SESSION_KEY);
        app(AuditContext::class)->loggingInWith(LoginMethod::Registration, $pending['provider']);
        Auth::login($user, true);

        return redirect('/home');
    }

    /**
     * A Fiók oldalról indított összekötés vége: a provider-fiók a belépett
     * userhez kerül, ha még senkihez nem tartozik, és a usernek nincs másik
     * fiókja ugyanennél a providernél. Az e-mail-címnek nem kell egyeznie -
     * épp így köthető össze egy eltérő című vagy e-mail nélküli
     * Google/Facebook-fiók.
     */
    private function linkToCurrentUser(string $provider, SocialiteUserContract $socialiteUser): RedirectResponse
    {
        $providerName = __('account.sign_in_method_'.$provider);

        try {
            app(SocialAccountLinkService::class)->link(
                Auth::user(),
                $provider,
                (string) $socialiteUser->getId(),
                $this->refreshTokenAttributes($provider, $socialiteUser),
            );
        } catch (SocialAccountLinkException $e) {
            return redirect()->route('account.edit')->with('error', __(
                $e->accountTaken ? 'account.social_connect_taken' : 'account.social_connect_already_linked',
                ['provider' => $providerName],
            ));
        }

        return redirect()->route('account.edit')->with('success', __('account.social_connected', ['provider' => $providerName]));
    }

    /**
     * Az Apple a visszatérési címre POST-ol (response_mode=form_post), cross-site:
     * a session-süti (SameSite=Lax) ilyenkor nem megy vele, ezért ez a route
     * session nélkül fut (routes/web.php, withoutMiddleware('web')), és csak a
     * kódot/state-et/hibát továbbítja egy átirányítással a GET callbackre, ami
     * már a user böngészőjének saját sessionjében fut. A form többi mezőjét (a
     * névvel ellátott user JSON-t, az id_token-t) szándékosan eldobjuk: a
     * felhasználót a callback a kódból, az Apple-től kapott id_token-ből állítja elő.
     */
    public function appleCallback(Request $request): RedirectResponse
    {
        abort_unless($this->providerEnabled('apple'), 404);

        return redirect()->route('social.callback', array_filter([
            'provider' => 'apple',
            'code' => $request->input('code'),
            'state' => $request->input('state'),
            'error' => $request->input('error'),
        ], is_string(...)));
    }

    /**
     * A tárolandó Apple refresh token (és az az OAuth kliens, amelynek kiadták:
     * a visszavonáshoz ugyanazt kell használni) - a többi providernél üres.
     *
     * @return array{refresh_token?: string|null, refresh_token_client_id?: string|null}
     */
    private function refreshTokenAttributes(string $provider, SocialiteUserContract $socialiteUser, bool $encryptForSession = false): array
    {
        $refreshToken = $provider === 'apple' ? ($socialiteUser->refreshToken ?? null) : null;

        if (! is_string($refreshToken) || $refreshToken === '') {
            return [];
        }

        return [
            'refresh_token' => $encryptForSession ? Crypt::encryptString($refreshToken) : $refreshToken,
            'refresh_token_client_id' => (string) config('services.apple.client_id'),
        ];
    }

    private function providerEnabled(string $provider): bool
    {
        return in_array($provider, LoginMethods::SOCIAL_PROVIDERS, true) && LoginMethods::isEnabled($provider);
    }

    /**
     * Köthető-e a provider-fiók automatikusan egy meglévő fiókhoz pusztán az
     * egyező e-mail-cím alapján. A Google a válaszában kifejezetten igazolja
     * a címet (email_verified), az Apple is (email_verified claim). A Facebooknál csak a dokumentációja szerint
     * megerősített a visszaadott cím, külön jelzés nincs - ha ez egyszer
     * nem teljesülne, az automatikus összekötés fiókátvétel lenne. Ezért ott
     * a cím tulajdonosa belépő linkkel erősíti meg (lásd confirmLinkByEmail()).
     */
    private function providerEmailMatchLinksAutomatically(string $provider): bool
    {
        return in_array($provider, ['google', 'apple'], true);
    }

    /**
     * A meglévő fiók címére belépő linket küld, és a sessionben megjegyzi
     * az összekötendő provider-fiókot (lásd App\Services\PendingSocialLinkService).
     * Kikapcsolt belépő link mellett marad a korábbi útmutatás: belépés a
     * korábbi móddal, majd összekötés a Fiók oldalon.
     */
    private function confirmLinkByEmail(string $provider, SocialiteUserContract $socialiteUser, User $existingUser): RedirectResponse
    {
        if (! LoginMethods::isEnabled('email_link')) {
            return redirect()->route('login')->withErrors(['social' => __('auth.social.email_exists')]);
        }

        app(PendingSocialLinkService::class)->remember($existingUser, $provider, (string) $socialiteUser->getId());
        app(LoginLinkService::class)->sendLink($existingUser->email, $existingUser);
        Session::put(LoginLinkController::SESSION_KEY, $existingUser->email);

        return redirect()->route('login.link')->with('status', __('auth.social.confirm_link_by_email', [
            'provider' => __('account.sign_in_method_'.$provider),
        ]));
    }

    private function emailIsVerifiedByProvider(string $provider, SocialiteUserContract $socialiteUser): bool
    {
        return match ($provider) {
            // A Google raw válasza tartalmazza az "email_verified" mezőt.
            'google' => (bool) ($socialiteUser->getRaw()['email_verified'] ?? false),
            // Az Apple id_token-je "email_verified" claim-et hordoz (a privát relay cím is igazolt).
            'apple' => filter_var($socialiteUser->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            // A Facebook Graph API - alapértelmezett engedélyekkel - csak
            // már saját maga által megerősített e-mail címet ad vissza.
            'facebook' => true,
            default => false,
        };
    }
}
