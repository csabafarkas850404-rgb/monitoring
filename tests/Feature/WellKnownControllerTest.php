<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Az iOS Universal Links / Android App Links hozzárendelés fájljai
 * (App\Http\Controllers\WellKnownController): publikusak, session/cookie és
 * webes kapuk nélküliek, átirányítás nélküliek, a tartalmuk a configból jön.
 */
class WellKnownControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string AASA = '/.well-known/apple-app-site-association';

    private const string ASSETLINKS = '/.well-known/assetlinks.json';

    private function configureApps(): void
    {
        config([
            'mobile.deep_links.ios.team_id' => 'ABCDE12345',
            'mobile.deep_links.ios.bundle_id' => 'hu.example.booker',
            'mobile.deep_links.android.package_name' => 'hu.example.booker',
            'mobile.deep_links.android.sha256_cert_fingerprints' => ['AA:BB:CC', 'DD:EE:FF'],
        ]);
    }

    public function test_the_apple_app_site_association_lists_the_app_and_the_deep_link_paths(): void
    {
        $this->configureApps();

        $response = $this->get(self::AASA);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'applinks' => [
                    'details' => [[
                        'appIDs' => ['ABCDE12345.hu.example.booker'],
                        'components' => [
                            ['/' => '/email/verify/*'],
                            ['/' => '/password/reset/*'],
                            ['/' => '/login/link/*'],
                            ['/' => '/account/email/confirm/*'],
                            ['/' => '/qr/accept/*'],
                        ],
                    ]],
                ],
            ]);
    }

    public function test_the_asset_links_list_the_package_and_the_certificate_fingerprints(): void
    {
        $this->configureApps();

        $this->get(self::ASSETLINKS)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([[
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'hu.example.booker',
                    'sha256_cert_fingerprints' => ['AA:BB:CC', 'DD:EE:FF'],
                ],
            ]]);
    }

    /**
     * Az AASA minden útvonalához tartozik valódi webes (GET) route: az app
     * csak olyan linket kap, amit a böngésző is ki tud szolgálni.
     */
    public function test_every_deep_link_path_matches_a_web_route(): void
    {
        $samples = [
            '/email/verify/*' => ['/email/verify/1/'.str_repeat('a', 40), 'verification.verify'],
            '/password/reset/*' => ['/password/reset/'.str_repeat('a', 64), 'password.reset'],
            '/login/link/*' => ['/login/link/'.str_repeat('a', 64), 'login.link.confirm'],
            '/account/email/confirm/*' => ['/account/email/confirm/1/'.str_repeat('a', 40), 'account.email.confirm'],
            '/qr/accept/*' => ['/qr/accept/'.str_repeat('a', 32), 'qr.accept'],
        ];

        $this->assertEqualsCanonicalizing(array_keys($samples), config('mobile.deep_links.paths'));

        foreach ($samples as [$uri, $routeName]) {
            $this->assertSame($routeName, Route::getRoutes()->match(Request::create($uri))->getName(), $uri);
        }
    }

    public function test_the_files_are_404_when_the_platform_is_not_configured(): void
    {
        config([
            'mobile.deep_links.ios.team_id' => null,
            'mobile.deep_links.ios.bundle_id' => null,
            'mobile.deep_links.android.package_name' => null,
            'mobile.deep_links.android.sha256_cert_fingerprints' => [],
        ]);

        $this->get(self::AASA)->assertNotFound();
        $this->get(self::ASSETLINKS)->assertNotFound();
    }

    public function test_a_partially_configured_platform_is_404(): void
    {
        config([
            'mobile.deep_links.ios.team_id' => 'ABCDE12345',
            'mobile.deep_links.ios.bundle_id' => '',
            'mobile.deep_links.android.package_name' => 'hu.example.booker',
            'mobile.deep_links.android.sha256_cert_fingerprints' => [],
        ]);

        $this->get(self::AASA)->assertNotFound();
        $this->get(self::ASSETLINKS)->assertNotFound();
    }

    public function test_one_platform_can_be_configured_without_the_other(): void
    {
        $this->configureApps();
        config(['mobile.deep_links.android.package_name' => null]);

        $this->get(self::AASA)->assertOk();
        $this->get(self::ASSETLINKS)->assertNotFound();
    }

    public function test_the_response_sets_no_cookie_and_does_not_redirect(): void
    {
        $this->configureApps();

        foreach ([self::AASA, self::ASSETLINKS] as $path) {
            $response = $this->get($path);

            $response->assertOk()->assertHeaderMissing('Location');
            $this->assertSame([], $response->headers->getCookies(), "{$path} nem állíthat sütit.");
        }
    }

    public function test_the_routes_skip_the_web_middleware_group(): void
    {
        foreach (['well-known.apple-app-site-association', 'well-known.assetlinks'] as $name) {
            $middleware = app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName($name));
            $webOnly = array_filter($middleware, fn ($class) => is_string($class) && (
                str_contains($class, 'StartSession')
                || str_contains($class, 'VerifyCsrfToken')
                || str_contains($class, 'PreventRequestForgery')
                || str_contains($class, 'Ensure')
            ));

            $this->assertSame([], array_values($webOnly), "{$name}: a webes middleware-ek nem futhatnak.");
        }
    }

    /**
     * Felfüggesztett, e-mailt nem megerősített vagy jogi elfogadásra váró
     * bejelentkezett user kérése sem kerülhet kapu-átirányításra: az OS nem
     * böngésző, nincs session, a válasz mindig a fájl.
     */
    public function test_a_signed_in_but_gated_user_still_gets_the_file(): void
    {
        $this->configureApps();
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->get(self::AASA)->assertOk();
        $this->actingAs($user)->get(self::ASSETLINKS)->assertOk();
    }

    public function test_the_response_is_publicly_cacheable_for_an_hour(): void
    {
        $this->configureApps();

        $this->get(self::AASA)->assertHeader('Cache-Control', 'max-age=3600, public');
    }
}
