<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Middleware\JwtAuthMiddleware;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Route-leltár: minden alkalmazás-route a route-on (routes/web.php,
 * routes/api.php) kéri a hitelesítést, vagy szerepel a szándékosan publikus
 * route-ok listáján. A middleware korábban részben csak a controller
 * konstruktorában volt (pl. /home, /qr/*) - egy "redundáns" konstruktor
 * törlése így észrevétlenül védtelenné tehette volna a route-ot.
 *
 * Kivétel az Auth::routes() (laravel/ui) scaffolding: ezek a controllerek a
 * csomag konvenciója szerint a konstruktorukban adják meg a middleware-üket,
 * a route-jaikat pedig a csomag regisztrálja.
 */
class RouteAuthenticationTest extends TestCase
{
    private const array AUTH_SCAFFOLDING_CONTROLLERS = [
        LoginController::class,
        RegisterController::class,
        ForgotPasswordController::class,
        ResetPasswordController::class,
        VerificationController::class,
        ConfirmPasswordController::class,
    ];

    /**
     * Vendégeknek szóló belépési/regisztrációs route-ok - bejelentkezve
     * nincs rajtuk keresnivaló ('guest').
     */
    private const array GUEST_ROUTES = [
        'login.link', 'login.link.send', 'login.link.resend', 'login.link.reset', 'login.link.confirm', 'login.link.consume',
        'login.phone', 'login.phone.send', 'login.phone.resend', 'login.phone.verify', 'login.phone.reset',
        'phone.complete', 'phone.complete.store',
        'social.redirect', 'social.complete', 'social.complete.store',
    ];

    /**
     * Bárki számára elérhető route-ok, az indokkal.
     */
    private const array PUBLIC_ROUTES = [
        'faq.index' => 'GYIK',
        'tools.show' => 'az ingyenes audit-eszközök belépő oldala (lead magnet): bárki megnyithatja',
        'tools.run' => 'az ingyenes audit-eszközök futtatása vendégként is: Turnstile, IP-alapú throttle, SSRF-ellenőrzött cím és domainenkénti cache védi',
        'referrals.capture' => 'a meghívó link: vendégként nyitják meg, csak egy kódot tesz a sessionbe és a regisztrációra irányít (throttle)',
        'partners.show' => 'a partneroldal tárhelycégeknek és ügynökségeknek: bárki megnyithatja, csak általános leírást és a kapcsolati címet mutatja (throttle)',
        'bot.show' => 'a User-Agentben hivatkozott bot-oldal: bárki megnyithatja, csak általános leírást és a publikus kimenő IP-ket mutatja',
        'bot.ips' => 'a fix kimenő IP-k listája szövegként a tűzfalak beállításához: publikus adat (throttle)',
        'health.monitoring' => 'a külső figyelő szolgáltatás életjel-végpontja: csak aggregált számokat ad (throttle)',
        'shared-reports.show' => 'az ügyfélnek küldött csak olvasható riport: a 40 karakteres véletlen token a hitelesítés (hash-elve tárolt, visszavonható, throttle)',
        'shared-reports.pdf' => 'a megosztott riport PDF-je: ugyanaz a token-védelem (throttle)',
        'seo.sitemap' => 'a keresőknek szánt sitemap.xml: csak nyilvános oldalak címei',
        'seo.robots' => 'a keresőknek szánt robots.txt: csak nyilvános szabályok',
        'status-page.show' => 'a monitoring termék publikus státuszoldala: a végfelhasználók látják (rövid ideig cache-elt, jelszavas oldalnál jelszó-kérés előzi meg)',
        'status-page.badge' => 'a státuszoldal beágyazható állapot-jelvénye (SVG): csak nyilvános, jelszó nélküli oldalé, session nélkül (throttle)',
        'status-page.uptime-badge' => 'a státuszoldal beágyazható uptime-jelvénye (SVG): csak nyilvános, jelszó nélküli oldalé, session nélkül (throttle)',
        'heartbeat.ping' => 'a heartbeat monitor jelzés-végpontja: a feladat hívja, a titkos token a hitelesítés (throttle, session nélkül)',
        'status-page.unlock' => 'a jelszavas státuszoldal feloldása: a jelszó a hitelesítés (throttle)',
        'impressum.index' => 'impresszum',
        'support.report.index' => 'hibabejelentő vendégeknek is',
        'support.report.store' => 'hibabejelentő vendégeknek is (throttle)',
        'legal-compliance::documents' => 'a jogi dokumentumok publikusak',
        'legal-compliance::documents.list' => 'a jogi dokumentumok publikusak',
        'error-reporter.subscribe' => 'a 500-as hibaoldal feliratkozó formja vendégeknek is: bejelentkezés nélkül is lehet értesítést kérni egy hiba javításáról',
        'language.update' => 'a nyelvválasztó vendégként is elérhető: csak a nyelv-sütit állítja be',
        'cookie-consent.store' => 'a süti-hozzájárulás vendégként is elérhető: csak a hozzájárulás-sütit állítja be',
        'cashier.webhook' => 'a Stripe hívja, az aláírást a Cashier ellenőrzi',
        'csrf-heartbeat' => 'a vendég űrlapok (belépés, regisztráció) CSRF-tokenjét is frissíti',
        'api.v1.faq.index' => 'a GYIK az app belépési problémáihoz is kell: nyilvános tartalom, nincs benne személyes adat (throttle IP szerint)',
        'api.v1.app.config' => 'az app indulási konfigurációja (verziók, belépési módok, URL-ek): bejelentkezés előtt kell, nincs benne személyes adat',
        'api.v1.auth.login' => 'API-belépés',
        'api.v1.auth.refresh' => 'a refresh token maga a hitelesítés',
        'api.v1.auth.register' => 'az app regisztrációja: vendég-végpont (throttle IP és e-mail szerint)',
        'api.v1.auth.email.resend' => 'aktiváló levél újraküldése e-mail-cím alapján: vendég-végpont, mindig egyforma válasz (throttle IP és e-mail szerint)',
        'api.v1.auth.email.verify' => 'az aktiváló levél aláírt linkje (aláírás + jelszó vagy átvétel) a hitelesítés',
        'api.v1.auth.password.forgot' => 'elfelejtett jelszó: vendég-végpont, mindig egyforma válasz (throttle IP és e-mail szerint)',
        'api.v1.auth.password.reset' => 'a levélbeli token a hitelesítés (throttle IP és e-mail szerint)',
        'api.v1.auth.social.login' => 'a provider tokenje a hitelesítés (Google/Apple JWKS-ellenőrzés, Facebook debug_token)',
        'api.v1.auth.social.complete' => 'a függő regisztráció tokenje a hitelesítés',
        'api.v1.auth.phone.send' => 'SMS-es belépés: vendég-végpont (throttle IP szerint, napi telefonszám-limitek); a kód a challenge_id-hez kötött',
        'api.v1.auth.phone.resend' => 'SMS-kód újraküldése a challenge_id-vel: vendég-végpont (throttle IP szerint, napi telefonszám-limitek)',
        'api.v1.auth.phone.verify' => 'az SMS-kód és a challenge_id a hitelesítés',
        'api.v1.auth.phone.complete' => 'a függő telefonos regisztráció tokenje a hitelesítés',
        'api.v1.auth.link.send' => 'belépő link kérése e-mail-cím alapján: vendég-végpont, mindig egyforma válasz (throttle IP és e-mail szerint)',
        'api.v1.auth.link.consume' => 'a levélbeli link tokenje a hitelesítés (throttle IP szerint)',
        'social.apple.callback' => 'az Apple POST visszatérési címe (form_post): csak átirányít a GET callbackre, nem módosít semmit',
        'well-known.apple-app-site-association' => 'az iOS (Apple CDN) hívja az app-hozzárendeléshez; csak a config-ból jövő app-azonosítókat tartalmazza, session és süti nélkül',
        'well-known.assetlinks' => 'az Android hívja az app-hozzárendeléshez; csak a config-ból jövő csomagnevet és ujjlenyomatot tartalmazza, session és süti nélkül',
        'social.callback' => 'a Google/Facebook visszatérési címe: vendégnek belépés/regisztráció, belépett usernek csak a Fiók oldalról indított saját összekötése',
    ];

    /**
     * @return list<string>
     */
    private function authenticatingMiddleware(): array
    {
        return ['auth', 'internal.secret', 'jwt.auth', JwtAuthMiddleware::strict()];
    }

    /**
     * Az alkalmazás saját controllereire mutató route-ok (a csomagok és a
     * closure-ök nélkül), a scaffolding controllerek kivételével.
     *
     * @return list<RoutingRoute>
     */
    private function applicationRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(function (RoutingRoute $route): bool {
                $controller = $route->getControllerClass();

                return $controller !== null
                    && str_starts_with($controller, 'App\\')
                    && ! in_array($controller, self::AUTH_SCAFFOLDING_CONTROLLERS, true);
            })
            ->values()
            ->all();
    }

    private function describe(RoutingRoute $route): string
    {
        return $route->getName() ?? implode('|', $route->methods()).' '.$route->uri();
    }

    public function test_every_application_route_requires_authentication_unless_it_is_deliberately_public(): void
    {
        $exempt = [...self::GUEST_ROUTES, ...array_keys(self::PUBLIC_ROUTES)];

        $unprotected = collect($this->applicationRoutes())
            ->reject(fn (RoutingRoute $route) => in_array($route->getName(), $exempt, true))
            ->reject(fn (RoutingRoute $route) => array_intersect($route->middleware(), $this->authenticatingMiddleware()) !== [])
            ->map(fn (RoutingRoute $route) => $this->describe($route))
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'Ezek a route-ok nem kérnek route-szintű hitelesítést, és nincsenek a publikus listán.');
    }

    public function test_guest_only_routes_declare_the_guest_middleware_on_the_route(): void
    {
        $missingGuest = collect($this->applicationRoutes())
            ->filter(fn (RoutingRoute $route) => in_array($route->getName(), self::GUEST_ROUTES, true))
            ->reject(fn (RoutingRoute $route) => in_array('guest', $route->middleware(), true))
            ->map(fn (RoutingRoute $route) => $this->describe($route))
            ->values()
            ->all();

        $this->assertSame([], $missingGuest);
    }

    public function test_every_listed_public_or_guest_route_exists(): void
    {
        $names = collect($this->applicationRoutes())->map(fn (RoutingRoute $route) => $route->getName())->filter()->all();

        $this->assertSame([], array_values(array_diff([...self::GUEST_ROUTES, ...array_keys(self::PUBLIC_ROUTES)], $names)));
    }
}
