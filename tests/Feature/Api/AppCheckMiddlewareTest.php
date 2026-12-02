<?php

namespace Tests\Feature\Api;

use App\Contracts\AppCheckVerifier;
use App\Exceptions\AppCheckVerificationException;
use App\Http\Middleware\LightThrottle;
use App\Http\Middleware\RequireAppCheck;
use App\Http\Middleware\ThrottleByEmail;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\SortedMiddleware;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * Az 'api.app-check' middleware (App\Http\Middleware\RequireAppCheck):
 * módok, az engedélyezett app-azonosítók, a replay-védelem (consume), a
 * Turnstile-tartalék és az infrastruktúra-hiba kezelése. A Firebase-ellenőrzés
 * hamis implementáció, hálózat nincs.
 */
class AppCheckMiddlewareTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private const string APP_ID = '1:123:android:abc';

    /** @var list<array{token: string, consume: bool}> */
    private array $verifyCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.app_check.app_ids' => [self::APP_ID], 'mobile.app_check.mode' => 'enforce']);

        $calls = &$this->verifyCalls;
        $this->app->instance(AppCheckVerifier::class, new class($calls) implements AppCheckVerifier
        {
            /** @param list<array{token: string, consume: bool}> $calls */
            public function __construct(private array &$calls) {}

            public function verify(string $token, bool $consume = false): string
            {
                $this->calls[] = ['token' => $token, 'consume' => $consume];

                return match ($token) {
                    'valid' => '1:123:android:abc',
                    'other-app' => '1:123:ios:zzz',
                    'replayed' => throw new AppCheckVerificationException('replayed'),
                    'down' => throw new AppCheckVerificationException('unavailable', true, 'JWKS elérhetetlen'),
                    default => throw new AppCheckVerificationException('invalid_token'),
                };
            }
        });
    }

    private function login(array $headers = [])
    {
        return $this->postJson('/api/v1/auth/login', [], $headers);
    }

    private function enableTurnstileFallback(bool $flag = true, ?string $secret = 'secret'): void
    {
        config(['mobile.app_check.turnstile_fallback' => $flag, 'services.turnstile.secret_key' => $secret]);
    }

    public function test_the_off_mode_does_nothing_and_never_calls_the_verifier(): void
    {
        config(['mobile.app_check.mode' => 'off']);

        $this->login(['X-Firebase-AppCheck' => 'invalid'])->assertUnprocessable();

        $this->assertSame([], $this->verifyCalls);
    }

    public function test_an_unknown_mode_value_behaves_as_off(): void
    {
        config(['mobile.app_check.mode' => 'enforced']);

        $this->login()->assertUnprocessable();
    }

    public function test_enforce_rejects_a_missing_token_with_a_localized_error(): void
    {
        $this->login(['Accept-Language' => 'de'])
            ->assertForbidden()
            ->assertExactJson(['message' => trans('api-errors.app_check_failed', [], 'de'), 'error' => 'app_check_failed']);

        $this->assertSame([], $this->verifyCalls);
    }

    public function test_enforce_rejects_an_invalid_token(): void
    {
        $this->login(['X-Firebase-AppCheck' => 'garbage'])->assertForbidden()->assertJsonPath('error', 'app_check_failed');
    }

    public function test_enforce_accepts_a_valid_token_of_an_allowed_app(): void
    {
        $this->login(['X-Firebase-AppCheck' => 'valid'])->assertUnprocessable()->assertJsonPath('error', 'validation_failed');
    }

    public function test_enforce_rejects_a_valid_token_of_an_app_that_is_not_allowed(): void
    {
        $this->login(['X-Firebase-AppCheck' => 'other-app'])->assertForbidden()->assertJsonPath('error', 'app_check_failed');
    }

    public function test_an_empty_app_id_list_accepts_any_app_of_the_project(): void
    {
        config(['mobile.app_check.app_ids' => []]);

        $this->login(['X-Firebase-AppCheck' => 'other-app'])->assertUnprocessable();
    }

    public function test_a_normal_route_verifies_without_replay_protection_and_a_sms_route_consumes_the_token(): void
    {
        $this->login(['X-Firebase-AppCheck' => 'valid']);
        $this->postJson('/api/v1/auth/phone/send', [], ['X-Firebase-AppCheck' => 'valid']);

        $this->assertSame([false, true], array_column($this->verifyCalls, 'consume'));
    }

    public function test_a_consumed_token_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/phone/send', [], ['X-Firebase-AppCheck' => 'replayed'])
            ->assertForbidden()
            ->assertJsonPath('error', 'app_check_failed');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'login' => ['POST', '/api/v1/auth/login', false],
            'register' => ['POST', '/api/v1/auth/register', true],
            'email resend' => ['POST', '/api/v1/auth/email/resend', false],
            'email verify' => ['POST', '/api/v1/auth/email/verify', false],
            'password forgot' => ['POST', '/api/v1/auth/password/forgot', false],
            'password reset' => ['POST', '/api/v1/auth/password/reset', false],
            'social complete' => ['POST', '/api/v1/auth/social/complete', false],
            'social login' => ['POST', '/api/v1/auth/social/google', false],
            'phone send' => ['POST', '/api/v1/auth/phone/send', true],
            'phone resend' => ['POST', '/api/v1/auth/phone/resend', true],
            'phone verify' => ['POST', '/api/v1/auth/phone/verify', false],
            'phone complete' => ['POST', '/api/v1/auth/phone/complete', false],
            'link send' => ['POST', '/api/v1/auth/link/send', false],
            'link consume' => ['POST', '/api/v1/auth/link/consume', false],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_the_guest_auth_routes_require_app_check_and_use_replay_protection_where_expected(string $method, string $uri, bool $consumes): void
    {
        $this->json($method, $uri)->assertForbidden()->assertJsonPath('error', 'app_check_failed');

        $this->json($method, $uri, [], ['X-Firebase-AppCheck' => 'valid']);

        $this->assertSame([$consumes], array_column($this->verifyCalls, 'consume'));
    }

    public function test_the_paid_authenticated_routes_require_app_check_after_authentication(): void
    {
        $headers = $this->confirmedHeadersFor(User::factory()->create());

        foreach ([
            '/api/v1/support/chat', '/api/v1/support/tickets',
            '/api/v1/account/phone', '/api/v1/account/phone/resend',
            '/api/v1/auth/confirm/code',
        ] as $uri) {
            $this->postJson($uri, [], $headers)->assertForbidden()->assertJsonPath('error', 'app_check_failed');
        }

        // Token nélkül előbb a hitelesítés dönt.
        $this->postJson('/api/v1/support/chat', [], ['X-Firebase-AppCheck' => 'valid'])->assertUnauthorized();
    }

    public function test_the_account_phone_routes_consume_the_token(): void
    {
        $headers = $this->confirmedHeadersFor(User::factory()->create()) + ['X-Firebase-AppCheck' => 'valid'];

        $this->postJson('/api/v1/account/phone', [], $headers);
        $this->postJson('/api/v1/account/phone/resend', [], $headers);

        $this->assertSame([true, true], array_column($this->verifyCalls, 'consume'));
    }

    public function test_the_config_faq_refresh_logout_and_me_routes_do_not_need_app_check(): void
    {
        $this->getJson('/api/v1/app/config')->assertOk();
        $this->getJson('/api/v1/faq')->assertOk();
        $this->postJson('/api/v1/auth/refresh')->assertStatus(422);
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertSame([], $this->verifyCalls);
    }

    public function test_report_mode_lets_everything_through_and_reports_each_reason_once_per_hour(): void
    {
        Exceptions::fake();
        config(['mobile.app_check.mode' => 'report']);

        $this->login()->assertUnprocessable();
        $this->login()->assertUnprocessable();
        $this->login(['X-Firebase-AppCheck' => 'garbage'])->assertUnprocessable();
        $this->login(['X-Firebase-AppCheck' => 'other-app'])->assertUnprocessable();
        $this->login(['X-Firebase-AppCheck' => 'valid'])->assertUnprocessable();

        Exceptions::assertReportedCount(3);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'App Check (report): missing'));
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'App Check (report): invalid_token'));
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'App Check (report): unknown_app'));
    }

    public function test_enforce_mode_does_not_report_routine_rejections(): void
    {
        Exceptions::fake();

        $this->login()->assertForbidden();
        $this->login(['X-Firebase-AppCheck' => 'garbage'])->assertForbidden();

        Exceptions::assertNothingReported();
    }

    public function test_an_infrastructure_failure_fails_closed_in_enforce_mode_and_is_reported(): void
    {
        Exceptions::fake();

        $this->login(['X-Firebase-AppCheck' => 'down'])->assertForbidden()->assertJsonPath('error', 'app_check_failed');
        $this->login(['X-Firebase-AppCheck' => 'down'])->assertForbidden();

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'infrastruktúra-hiba'));
    }

    public function test_a_valid_turnstile_token_is_accepted_as_a_fallback(): void
    {
        $this->enableTurnstileFallback();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->login(['X-Turnstile-Token' => 'ts-token'])->assertUnprocessable();

        Http::assertSent(fn ($request): bool => $request['response'] === 'ts-token' && $request['secret'] === 'secret');
    }

    public function test_the_turnstile_fallback_also_covers_an_invalid_app_check_token(): void
    {
        $this->enableTurnstileFallback();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->login(['X-Firebase-AppCheck' => 'garbage', 'X-Turnstile-Token' => 'ts-token'])->assertUnprocessable();
    }

    public function test_an_invalid_turnstile_token_is_rejected(): void
    {
        $this->enableTurnstileFallback();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->login(['X-Turnstile-Token' => 'bad'])->assertForbidden();
    }

    public function test_the_turnstile_fallback_is_ignored_when_the_flag_is_off(): void
    {
        $this->enableTurnstileFallback(flag: false);
        Http::fake();

        $this->login(['X-Turnstile-Token' => 'ts-token'])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_the_turnstile_fallback_is_ignored_without_a_configured_secret(): void
    {
        $this->enableTurnstileFallback(secret: null);
        Http::fake();

        $this->login(['X-Turnstile-Token' => 'ts-token'])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_a_valid_turnstile_token_rescues_an_infrastructure_failure_which_is_still_reported(): void
    {
        Exceptions::fake();
        $this->enableTurnstileFallback();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->login(['X-Firebase-AppCheck' => 'down', 'X-Turnstile-Token' => 'ts-token'])->assertUnprocessable();

        Exceptions::assertReportedCount(1);
    }

    public function test_mode_resolution_is_case_insensitive(): void
    {
        config(['mobile.app_check.mode' => ' ENFORCE ']);

        $this->assertSame(RequireAppCheck::MODE_ENFORCE, RequireAppCheck::mode());
    }

    /**
     * A sorrendet a Laravel middleware-prioritása adja (a throttle és a throttle.light
     * a prioritási listán van, az api.app-check és a throttle.email nincs): az
     * IP-nkénti korlát az App Check ELŐTT fut, így a Turnstile-tartalék és a
     * replay-ellenőrzés külső hívásai IP-nként korlátosak; az e-mail-címenkénti
     * korlát UTÁNA, hogy egy hitelesítetlen bot ne zárhassa ki a cím tulajdonosát.
     */
    public function test_the_ip_throttle_runs_before_and_the_email_throttle_after_the_app_check(): void
    {
        $passwordForgot = $this->sortedMiddlewareClasses('api.v1.auth.password.forgot');

        $this->assertLessThan(array_search(RequireAppCheck::class, $passwordForgot, true), array_search(LightThrottle::class, $passwordForgot, true));
        $this->assertGreaterThan(array_search(RequireAppCheck::class, $passwordForgot, true), array_search(ThrottleByEmail::class, $passwordForgot, true));

        // A névvel hivatkozott (RateLimiter::for) limiter a standard throttle-on marad.
        $login = $this->sortedMiddlewareClasses('api.v1.auth.login');

        $this->assertLessThan(array_search(RequireAppCheck::class, $login, true), array_search(ThrottleRequests::class, $login, true));

        $phoneSend = $this->sortedMiddlewareClasses('api.v1.auth.phone.send');

        $this->assertLessThan(array_search(RequireAppCheck::class, $phoneSend, true), array_search(LightThrottle::class, $phoneSend, true));
    }

    /**
     * Az útvonal middleware-osztályai abban a sorrendben, ahogy a router futtatja őket.
     *
     * @return list<string>
     */
    private function sortedMiddlewareClasses(string $routeName): array
    {
        // A HTTP kernel tölti fel a router middleware-csoportjait és aliasait.
        $this->app->make(HttpKernel::class);
        $router = $this->app->make('router');
        $route = $router->getRoutes()->getByName($routeName);

        $middleware = (new SortedMiddleware($router->middlewarePriority, $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware())))->all();

        return array_values(array_map(fn (string $name): string => explode(':', $name, 2)[0], $middleware));
    }
}
