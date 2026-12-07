<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Audit\MonitorAuditRunner;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorAuditRunnerTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private const string GOOD_PAGE = '<!doctype html><html lang="en"><head><title>A perfectly good page title</title>'
        .'<meta name="description" content="A helpful description of the page that is long enough to be useful to readers.">'
        .'<link rel="canonical" href="https://example.com/"></head><body><h1>Welcome</h1><h2>Sub</h2>'
        .'<a href="/about">About</a><a href="/missing">Gone</a><img src="/a.png" alt="A cat"></body></html>';

    /** @var array<string, array{int, string, array<string, string>}> */
    private array $routes = [];

    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        $secure = ['Strict-Transport-Security' => 'max-age=1', 'Content-Security-Policy' => "frame-ancestors 'none'", 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer'];
        $this->routes = [
            'GET https://example.com/' => [200, self::GOOD_PAGE, ['Content-Type' => 'text/html; charset=utf-8', ...$secure]],
            'GET https://example.com/robots.txt' => [200, "User-agent: *\nDisallow:\nSitemap: https://example.com/sitemap.xml", ['Content-Type' => 'text/plain']],
            'GET https://example.com/sitemap.xml' => [200, '<urlset/>', []],
            'GET http://example.com/' => [302, '', ['Location' => 'https://example.com/']],
            'HEAD https://example.com/about' => [200, '', []],
            'HEAD https://example.com/missing' => [404, '', []],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $key = $request->method().' '.$request->url();
            $this->requested[] = $key;

            if (! isset($this->routes[$key])) {
                return Http::response('', 404);
            }

            [$status, $body, $headers] = $this->routes[$key];

            return Http::response($body, $status, $headers);
        });
    }

    private function monitor(string $url = 'https://example.com/'): Monitor
    {
        return Monitor::factory()->up()->create(['url' => $url]);
    }

    /**
     * @return array<string, list<string>> kategória => problémakódok
     */
    private function issuesOf(MonitorAudit $audit): array
    {
        $result = [];
        foreach ($audit->issues as $issue) {
            $result[$issue->category->value][] = $issue->code;
        }

        return $result;
    }

    public function test_a_well_built_page_only_has_the_broken_link_and_gets_a_high_score(): void
    {
        $monitor = $this->monitor();

        $audit = app(MonitorAuditRunner::class)->run($monitor)->load('issues');

        $this->assertSame(['links' => ['broken_link']], $this->issuesOf($audit));
        $issue = $audit->issues->sole();
        $this->assertSame('https://example.com/missing', $issue->url);
        $this->assertSame(['status' => 404], $issue->message_params);
        $this->assertSame(AuditIssueCategory::Links, $issue->category);
        $this->assertSame(AuditIssueSeverity::Warning, $issue->severity);
        $this->assertSame(2, $audit->summary['links_checked']);
        $this->assertSame(1, $audit->summary['broken_links']);
        $this->assertTrue($audit->summary['applicable']);
        $this->assertSame(['links' => ['warning' => 1]], $audit->summary['counts']);
        $this->assertGreaterThanOrEqual(95, $audit->score);
        $this->assertSame($audit->score, $monitor->fresh()->health_score);
    }

    public function test_a_problem_page_collects_findings_from_every_category(): void
    {
        $this->routes['GET https://example.com/'] = [200, '<html><head></head><body><img src="http://cdn.example.com/a.png"><input type="text"><a href="/x"></a></body></html>', ['Content-Type' => 'text/html']];
        $this->routes['GET https://example.com/robots.txt'] = [404, '', []];
        unset($this->routes['GET https://example.com/sitemap.xml']);
        $this->routes['GET http://example.com/'] = [200, 'plain http', []];
        $monitor = $this->monitor();

        $audit = app(MonitorAuditRunner::class)->run($monitor)->load('issues');
        $issues = $this->issuesOf($audit);

        $this->assertEqualsCanonicalizing(['missing_title', 'missing_meta_description', 'missing_canonical', 'missing_h1', 'robots_txt_missing', 'sitemap_missing'], array_diff($issues['seo'], []));
        $this->assertEqualsCanonicalizing(['missing_html_lang', 'images_without_alt', 'form_fields_without_label', 'empty_links'], $issues['accessibility']);
        $this->assertContains('mixed_content', $issues['technical']);
        $this->assertContains('no_https_redirect', $issues['technical']);
        $this->assertContains('missing_strict_transport_security', $issues['technical']);
        $this->assertContains('missing_content_security_policy', $issues['technical']);
        $this->assertLessThan(60, $audit->score);
        $this->assertSame($audit->score, $monitor->fresh()->health_score);
    }

    public function test_an_http_to_https_redirect_or_a_closed_port_80_is_not_a_finding(): void
    {
        $monitor = $this->monitor();
        $this->assertNotContains('no_https_redirect', $this->issuesOf(app(MonitorAuditRunner::class)->run($monitor)->load('issues'))['technical'] ?? []);

        Http::fake(fn (Request $request) => $request->url() === 'http://example.com/' ? throw new ConnectionException('cURL error 7: refused') : Http::response('', 404));
        $this->assertNotContains('no_https_redirect', $this->issuesOf(app(MonitorAuditRunner::class)->run($this->monitor())->load('issues'))['technical'] ?? []);
    }

    public function test_a_robots_txt_that_blocks_everything_is_critical(): void
    {
        $this->routes['GET https://example.com/robots.txt'] = [200, "User-agent: *\nDisallow: /\n", ['Content-Type' => 'text/plain']];

        $audit = app(MonitorAuditRunner::class)->run($this->monitor())->load('issues');

        $blocking = $audit->issues->firstWhere('code', 'robots_txt_blocks_all');
        $this->assertSame(AuditIssueSeverity::Critical, $blocking->severity);
        $this->assertContains('GET https://example.com/sitemap.xml', $this->requested);
    }

    public function test_the_default_sitemap_is_not_requested_when_robots_txt_declares_one(): void
    {
        app(MonitorAuditRunner::class)->run($this->monitor());

        $this->assertNotContains('GET https://example.com/sitemap.xml', $this->requested);
    }

    public function test_an_unreachable_homepage_is_one_critical_finding_and_only_availability_counts(): void
    {
        $this->routes['GET https://example.com/'] = [500, 'oops', []];
        $monitor = $this->monitor();

        $audit = app(MonitorAuditRunner::class)->run($monitor)->load('issues');

        $this->assertSame(['technical' => ['homepage_unreachable']], $this->issuesOf($audit));
        $this->assertSame(['status' => 500], $audit->issues->sole()->message_params);
        $this->assertFalse($audit->summary['applicable']);
        $this->assertSame(100, $audit->score);
        $this->assertSame([], array_filter($this->requested, fn (string $key): bool => str_contains($key, 'robots') || str_contains($key, 'HEAD')));
    }

    public function test_a_connection_failure_is_an_unreachable_homepage(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));

        $audit = app(MonitorAuditRunner::class)->run($this->monitor())->load('issues');

        $this->assertSame(['technical' => ['homepage_unreachable']], $this->issuesOf($audit));
        $this->assertNull($audit->issues->sole()->message_params);
    }

    public function test_a_non_html_target_is_audited_as_not_applicable(): void
    {
        $this->routes['GET https://example.com/'] = [200, '{"ok":true}', ['Content-Type' => 'application/json']];

        $audit = app(MonitorAuditRunner::class)->run($this->monitor())->load('issues');

        $this->assertContains('not_html_page', $this->issuesOf($audit)['technical']);
        $this->assertNotContains('missing_title', $this->issuesOf($audit)['seo'] ?? []);
        $this->assertFalse($audit->summary['applicable']);
    }

    public function test_only_the_configured_number_of_links_is_checked_and_bot_blocking_statuses_are_not_broken(): void
    {
        config()->set('monitoring.audit_max_links', 3);
        $links = implode('', array_map(fn (int $i): string => '<a href="/p'.$i.'">p'.$i.'</a>', range(1, 6)));
        $this->routes['GET https://example.com/'] = [200, '<html lang="en"><head><title>A perfectly good page title</title></head><body>'.$links.'</body></html>', ['Content-Type' => 'text/html']];
        $this->routes['HEAD https://example.com/p1'] = [403, '', []];
        $this->routes['HEAD https://example.com/p2'] = [429, '', []];
        $this->routes['HEAD https://example.com/p3'] = [410, '', []];

        $audit = app(MonitorAuditRunner::class)->run($this->monitor());

        $this->assertSame(3, $audit->summary['links_checked']);
        $this->assertSame(1, $audit->summary['broken_links']);
        $this->assertNotContains('HEAD https://example.com/p4', $this->requested);
    }

    public function test_a_link_whose_server_rejects_head_is_retried_with_get(): void
    {
        $this->routes['HEAD https://example.com/about'] = [405, '', []];
        $this->routes['GET https://example.com/about'] = [200, '', []];
        $this->routes['HEAD https://example.com/missing'] = [200, '', []];

        $audit = app(MonitorAuditRunner::class)->run($this->monitor());

        $this->assertContains('GET https://example.com/about', $this->requested);
        $this->assertSame(0, $audit->summary['broken_links']);
    }

    public function test_the_reported_broken_links_are_capped_but_all_are_counted(): void
    {
        config()->set('monitoring.audit_max_reported_broken_links', 2);
        $links = implode('', array_map(fn (int $i): string => '<a href="/gone'.$i.'">g</a>', range(1, 5)));
        $this->routes['GET https://example.com/'] = [200, '<html lang="en"><head><title>A perfectly good page title</title></head><body>'.$links.'</body></html>', ['Content-Type' => 'text/html']];

        $audit = app(MonitorAuditRunner::class)->run($this->monitor())->load('issues');

        $this->assertSame(5, $audit->summary['broken_links']);
        $this->assertSame(2, $audit->issues->where('code', 'broken_link')->count());
    }

    public function test_tcp_monitors_are_not_audited(): void
    {
        $this->assertNull(app(MonitorAuditRunner::class)->run(Monitor::factory()->tcpPort()->create()));
        $this->assertDatabaseCount('monitor_audits', 0);
    }

    public function test_every_request_goes_through_the_safe_client(): void
    {
        $this->app->instance(HostResolver::class, new FakeHostResolver(['internal.example.com' => ['10.0.0.5']]));
        $monitor = Monitor::factory()->up()->create(['url' => 'https://internal.example.com/']);

        $audit = app(MonitorAuditRunner::class)->run($monitor)->load('issues');

        $this->assertSame(['technical' => ['homepage_unreachable']], $this->issuesOf($audit));
        $this->assertSame([], $this->requested);
    }

    private function premiumMonitor(): Monitor
    {
        return Monitor::factory()->for($this->userOn(SubscriptionPlan::Premium))->up()->create(['url' => 'https://example.com/']);
    }

    /**
     * @param  list<string>  $paths
     */
    private function sitemapWith(array $paths): void
    {
        $urls = implode('', array_map(fn (string $path): string => '<url><loc>'.$path.'</loc></url>', $paths));
        $this->routes['GET https://example.com/sitemap.xml'] = [200, '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>', ['Content-Type' => 'application/xml']];
    }

    private function htmlPage(string $title = 'A perfectly good page title'): array
    {
        return [200, '<!doctype html><html lang="en"><head><title>'.$title.'</title><meta name="description" content="A helpful description of the page that is long enough to be useful to readers."><link rel="canonical" href="https://example.com/x"></head><body><h1>Hi</h1></body></html>', ['Content-Type' => 'text/html']];
    }

    public function test_a_premium_audit_also_checks_the_sitemap_pages_and_reports_their_issues_with_the_url(): void
    {
        $this->sitemapWith(['https://example.com/', 'https://example.com/page-a', 'https://example.com/page-b', 'https://other.com/x', 'https://example.com/page-c']);
        $this->routes['GET https://example.com/page-a'] = $this->htmlPage('');
        $this->routes['GET https://example.com/page-b'] = $this->htmlPage();

        $audit = app(MonitorAuditRunner::class)->run($this->premiumMonitor())->load('issues');

        $this->assertSame(2, $audit->summary['pages_checked']);
        $missing = $audit->issues->firstWhere('code', 'missing_title');
        $this->assertSame('https://example.com/page-a', $missing->url);
        $this->assertNull($audit->issues->where('url', 'https://example.com/page-b')->first());
        $this->assertNotContains('GET https://other.com/x', $this->requested);
    }

    public function test_a_free_audit_does_not_visit_sitemap_pages(): void
    {
        $this->sitemapWith(['https://example.com/page-a']);
        $this->routes['GET https://example.com/page-a'] = $this->htmlPage('');

        $audit = app(MonitorAuditRunner::class)->run($this->monitor());

        $this->assertNotContains('GET https://example.com/page-a', $this->requested);
        $this->assertArrayNotHasKey('pages_checked', $audit->summary);
    }

    public function test_the_number_of_sitemap_pages_is_capped_by_the_plan(): void
    {
        $paths = array_map(fn (int $i): string => 'https://example.com/p'.$i, range(1, 70));
        $this->sitemapWith($paths);
        foreach ($paths as $path) {
            $this->routes['GET '.$path] = $this->htmlPage();
        }

        $audit = app(MonitorAuditRunner::class)->run($this->premiumMonitor());

        $this->assertSame(50, $audit->summary['pages_checked']);
        $this->assertCount(50, array_filter($this->requested, fn (string $key): bool => str_starts_with($key, 'GET https://example.com/p')));
    }

    public function test_a_sitemap_index_is_followed_to_its_child_sitemaps(): void
    {
        $this->routes['GET https://example.com/sitemap.xml'] = [200, '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://example.com/s1.xml</loc></sitemap></sitemapindex>', []];
        $this->routes['GET https://example.com/s1.xml'] = [200, '<urlset><url><loc>https://example.com/child-page</loc></url></urlset>', []];
        $this->routes['GET https://example.com/robots.txt'] = [404, '', []];
        $this->routes['GET https://example.com/child-page'] = $this->htmlPage();

        $audit = app(MonitorAuditRunner::class)->run($this->premiumMonitor());

        $this->assertSame(1, $audit->summary['pages_checked']);
    }

    public function test_the_page_audit_stops_when_the_time_budget_is_used_up(): void
    {
        config()->set('monitoring.audit_page_budget_seconds', -1);
        $this->sitemapWith(['https://example.com/page-a']);
        $this->routes['GET https://example.com/page-a'] = $this->htmlPage('');

        $audit = app(MonitorAuditRunner::class)->run($this->premiumMonitor());

        $this->assertSame(0, $audit->summary['pages_checked']);
        $this->assertNotContains('GET https://example.com/page-a', $this->requested);
    }
}
