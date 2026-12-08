<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;
use App\Domain\Monitoring\Http\Controllers\PublicToolController;
use App\Domain\Monitoring\Services\FreeAuditService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\Support\Monitoring\FakeTlsCertificateFetcher;
use Tests\TestCase;

class FreeToolsTest extends TestCase
{
    use RefreshDatabase;

    private const string PAGE = '<!doctype html><html><head><title>Hi</title></head><body><a href="/about">About</a><a href="/gone">Gone</a><img src="a.png"></body></html>';

    /** @var list<bool> */
    private array $turnstileAnswers = [];

    private ?int $everythingReturns = null;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34'], 'internal.example.com' => ['10.0.0.5']]));
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'challenges.cloudflare.com')) {
                return Http::response(['success' => array_shift($this->turnstileAnswers) ?? true]);
            }

            if ($this->everythingReturns !== null) {
                return Http::response('', $this->everythingReturns);
            }

            return match ($request->method().' '.$request->url()) {
                'GET https://example.com/' => Http::response(self::PAGE, 200, ['Content-Type' => 'text/html', 'Strict-Transport-Security' => 'max-age=1', 'X-Content-Type-Options' => 'nosniff']),
                'HEAD https://example.com/about' => Http::response('', 200),
                'HEAD https://example.com/gone' => Http::response('', 404),
                'GET http://example.com/' => Http::response('', 302, ['Location' => 'https://example.com/']),
                default => Http::response('', 404),
            };
        });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tools(): array
    {
        return array_combine(FreeAuditService::TOOLS, array_map(fn (string $tool): array => [$tool], FreeAuditService::TOOLS));
    }

    #[DataProvider('tools')]
    public function test_every_tool_page_is_public_and_search_friendly(string $tool): void
    {
        $this->withHeader('Accept-Language', 'en')->get(route('tools.show', $tool))
            ->assertOk()
            ->assertSee('name="description"', false)
            ->assertSee('rel="canonical" href="'.route('tools.show', $tool).'"', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('name="url"', false)
            ->assertSee(__('monitoring.tools.items.'.$tool.'.h1', [], 'en'));
    }

    public function test_an_unknown_tool_is_not_found(): void
    {
        $this->get('/tools/nothing')->assertNotFound();
        $this->post('/tools/nothing', ['url' => 'example.com'])->assertNotFound();
    }

    public function test_the_website_audit_shows_the_score_issues_and_tips_without_logging_in(): void
    {
        $response = $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'website-audit'), ['url' => 'example.com']);

        $response->assertOk()
            ->assertSee('Result: https://example.com/')
            ->assertSee('Broken internal link (HTTP 404).')
            ->assertSee('https://example.com/gone')
            ->assertSee('Internal links checked: 2, of which broken: 1.')
            ->assertSee('The page title is too short')
            ->assertSee('Sign up for free')
            ->assertSee(route('register'), false);
        $this->assertSame('https://example.com/', session(PublicToolController::SESSION_KEY));
    }

    public function test_a_second_request_for_the_same_address_uses_the_cache(): void
    {
        $this->post(route('tools.run', 'website-audit'), ['url' => 'example.com'])->assertOk();
        $sent = count(Http::recorded());

        $this->post(route('tools.run', 'website-audit'), ['url' => 'EXAMPLE.com'])->assertOk();

        $this->assertSame($sent, count(Http::recorded()));
        $this->assertTrue(Cache::has(FreeAuditService::cacheKey('website-audit', 'https://example.com/')));
        $this->assertFalse(Cache::has(FreeAuditService::cacheKey('broken-link-checker', 'https://example.com/')));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedInput(): array
    {
        return [
            'empty' => ['', 'url'],
            'private ip' => ['http://127.0.0.1/', 'url'],
            'metadata address' => ['http://169.254.169.254/latest/', 'url'],
            'localhost' => ['localhost', 'url'],
            'host resolving privately' => ['internal.example.com', 'url'],
            'unresolvable host' => ['does-not-exist.example.org', 'url'],
            'ftp' => ['ftp://example.com/', 'url'],
            'forbidden port' => ['example.com:22', 'url'],
            'spaces' => ['exa mple.com', 'url'],
            'credentials' => ['user:pass@example.com', 'url'],
        ];
    }

    #[DataProvider('refusedInput')]
    public function test_unsafe_or_malformed_addresses_are_refused_without_any_request(string $input, string $field): void
    {
        $this->post(route('tools.run', 'website-audit'), ['url' => $input])->assertSessionHasErrors($field);

        Http::assertNothingSent();
        $this->assertNull(session(PublicToolController::SESSION_KEY));
    }

    public function test_the_turnstile_check_blocks_requests_without_a_valid_token(): void
    {
        config()->set('services.turnstile.secret_key', 'secret');
        $this->turnstileAnswers = [true];

        $this->post(route('tools.run', 'website-audit'), ['url' => 'example.com'])->assertSessionHasErrors('cf-turnstile-response');
        $this->post(route('tools.run', 'website-audit'), ['url' => 'example.com', 'cf-turnstile-response' => 'token'])->assertOk();
    }

    public function test_running_a_tool_is_throttled_per_visitor(): void
    {
        foreach (range(1, 6) as $ignored) {
            $this->post(route('tools.run', 'ssl-checker'), ['url' => 'example.com'])->assertOk();
        }

        $this->post(route('tools.run', 'ssl-checker'), ['url' => 'example.com'])->assertStatus(429);
    }

    public function test_the_ssl_checker_reports_validity_expiry_and_issuer(): void
    {
        $this->app->instance(TlsCertificateFetcher::class, new FakeTlsCertificateFetcher(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(45)->addHour()->timestamp, ['example.com'])));

        $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'ssl-checker'), ['url' => 'example.com'])
            ->assertOk()
            ->assertSee('The certificate is valid.')
            ->assertSee('Expires: '.now()->addDays(45)->format('Y-m-d').' (in 45 days)')
            ->assertSee("Let's Encrypt");
    }

    public function test_the_ssl_checker_explains_an_expired_certificate(): void
    {
        $this->app->instance(TlsCertificateFetcher::class, new FakeTlsCertificateFetcher(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->subDays(3)->timestamp, ['example.com'])));

        $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'ssl-checker'), ['url' => 'example.com'])
            ->assertOk()
            ->assertSee('The certificate has expired.')
            ->assertDontSee('The certificate is valid.');
    }

    public function test_the_broken_link_checker_lists_only_broken_links(): void
    {
        $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'broken-link-checker'), ['url' => 'example.com'])
            ->assertOk()
            ->assertSee('HTTP 404')
            ->assertSee('https://example.com/gone')
            ->assertDontSee('https://example.com/about');
    }

    public function test_the_security_headers_checker_marks_present_and_missing_headers(): void
    {
        $html = $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'security-headers-checker'), ['url' => 'example.com'])->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'Present'));
        $this->assertSame(3, substr_count($html, 'Missing'));
        $this->assertStringContainsString('Add the X-Frame-Options: SAMEORIGIN header', $html);
    }

    public function test_an_unreachable_site_gets_a_clear_message_instead_of_a_score(): void
    {
        $this->everythingReturns = 503;

        $this->withHeader('Accept-Language', 'en')->post(route('tools.run', 'website-audit'), ['url' => 'example.com'])
            ->assertOk()
            ->assertSee('The home page is not reachable');
    }

    public function test_the_call_to_action_depends_on_whether_the_visitor_is_logged_in(): void
    {
        $this->post(route('tools.run', 'website-audit'), ['url' => 'example.com'])->assertSee(route('register'), false)->assertDontSee('monitors/create', false);

        $this->actingAs(User::factory()->create())->post(route('tools.run', 'website-audit'), ['url' => 'example.com'])
            ->assertSee(route('monitors.create', ['url' => 'https://example.com/']), false);
    }

    public function test_the_create_form_is_prefilled_from_the_tool_link(): void
    {
        $this->actingAs(User::factory()->create())->get(route('monitors.create', ['url' => 'https://example.com/']))
            ->assertOk()
            ->assertSee('value="https://example.com/"', false)
            ->assertSee('value="example.com"', false);
    }

    public function test_addresses_are_normalised(): void
    {
        $service = app(FreeAuditService::class);

        $this->assertSame('https://example.com/', $service->normalize('example.com'));
        $this->assertSame('https://example.com/?a=1', $service->normalize('example.com?a=1'));
        $this->assertSame('http://example.com/a?b=1', $service->normalize(' http://example.com/a?b=1 '));
    }
}
