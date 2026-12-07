<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Models\MonitorAuditIssue;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Services\MonitorUptimeCalculator;
use App\Domain\Monitoring\Services\ResponseTimeSeries;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitorShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00'));
    }

    private function stat(Monitor $monitor, string $date, int $checks, int $failures): void
    {
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => $date, 'checks' => $checks, 'failures' => $failures, 'uptime_percent' => 100]);
    }

    public function test_uptime_is_weighted_by_checks_over_stats_plus_todays_raw_results(): void
    {
        $monitor = Monitor::factory()->create();
        $this->stat($monitor, '2026-12-06', 1000, 10);
        $this->stat($monitor, '2026-12-01', 1000, 0);
        $this->stat($monitor, '2026-11-20', 1000, 50);
        $this->stat($monitor, '2026-11-01', 1000, 100);
        $this->stat($monitor, '2026-09-20', 1000, 0);
        $this->stat($monitor, '2026-07-01', 1000, 500);
        MonitorCheckResult::factory()->for($monitor)->count(9)->create(['checked_at' => '2026-12-07 08:00:00']);
        MonitorCheckResult::factory()->for($monitor)->failed()->create(['checked_at' => '2026-12-07 09:00:00']);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => '2026-12-06 13:00:00']);

        $uptime = app(MonitorUptimeCalculator::class)->forMonitor($monitor);

        $percent = fn (int $checks, int $failures): float => round(($checks - $failures) / $checks * 100, 2);
        // 24 óra: a mai 10 mérés + a tegnap 13:00-s; a 7/30/90 nap: a lezárt napok aggregátuma + a mai nyers mérések.
        $this->assertSame($percent(11, 1), $uptime['24h']);
        $this->assertSame($percent(2010, 11), $uptime['7d']);
        $this->assertSame($percent(3010, 61), $uptime['30d']);
        $this->assertSame($percent(5010, 161), $uptime['90d']);
    }

    public function test_uptime_is_null_without_any_data(): void
    {
        $uptime = app(MonitorUptimeCalculator::class)->forMonitor(Monitor::factory()->create());

        $this->assertSame(['24h' => null, '7d' => null, '30d' => null, '90d' => null], $uptime);
    }

    public function test_the_response_series_buckets_results_in_15_minute_steps(): void
    {
        $monitor = Monitor::factory()->create();
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => '2026-12-07 10:01:00', 'response_time_ms' => 100]);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => '2026-12-07 10:07:00', 'response_time_ms' => 300]);
        MonitorCheckResult::factory()->for($monitor)->failed()->create(['checked_at' => '2026-12-07 10:20:00']);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => '2026-12-05 10:00:00', 'response_time_ms' => 999]);

        $series = app(ResponseTimeSeries::class)->last24Hours($monitor);

        $this->assertCount(2, $series);
        $this->assertSame(200, $series[0]['avg_ms']);
        $this->assertFalse($series[0]['had_failure']);
        $this->assertNull($series[1]['avg_ms']);
        $this->assertTrue($series[1]['had_failure']);
    }

    public function test_the_page_shows_uptime_incidents_ssl_and_the_chart(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->down()->create(['name' => 'Webshop', 'url' => 'https://shop.example.com/']);
        $monitor->forceFill(['ssl_expires_at' => now()->addDays(12)->addHour(), 'domain_expires_at' => now()->subDays(1)])->save();
        $this->stat($monitor, '2026-12-06', 100, 0);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subHour(), 'response_time_ms' => 250]);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subMinutes(30), 'response_time_ms' => 350]);
        MonitorIncident::factory()->for($monitor)->create(['started_at' => now()->subMinutes(20), 'last_error' => 'unexpected_status: 503']);
        MonitorIncident::factory()->for($monitor)->resolved()->create(['started_at' => now()->subDays(3), 'resolved_at' => now()->subDays(3)->addMinutes(42), 'last_error' => 'timeout']);
        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('Webshop')
            ->assertSee('https://shop.example.com/')
            ->assertSee('Unexpected HTTP status code: 503.')
            ->assertSee('Timeout: the server did not respond in time.')
            ->assertSee('Ongoing')
            ->assertSee('Resolved')
            ->assertSee('Expires: 2026-12-19 (in 12 days)', false)
            ->assertSee('Expired: 2026-12-06')
            ->assertSee('<svg', false)
            ->assertSee('300 ms')
            ->assertSee('Down');
    }

    public function test_a_monitor_without_data_shows_friendly_placeholders(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();

        $this->actingAs($user)->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee(__('monitoring.detail.incidents_none'))
            ->assertSee(__('monitoring.detail.response_none'))
            ->assertSee(__('monitoring.detail.audit_none'))
            ->assertSee(__('monitoring.detail.no_data'));
    }

    public function test_the_latest_audit_is_shown_by_category_with_tips_and_falls_back_to_the_issue_code(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->up()->create();
        MonitorAudit::factory()->for($monitor)->create(['ran_at' => now()->subDays(2), 'summary' => ['applicable' => true]]);
        $audit = MonitorAudit::factory()->for($monitor)->create(['ran_at' => now()->subHour(), 'summary' => ['applicable' => true, 'links_checked' => 12, 'broken_links' => 1]]);
        MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Accessibility, 'severity' => AuditIssueSeverity::Warning, 'code' => 'images_without_alt', 'message_params' => ['count' => 3]]);
        MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Links, 'severity' => AuditIssueSeverity::Warning, 'code' => 'broken_link', 'message_params' => ['status' => 404], 'url' => 'https://shop.example.com/gone']);
        MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Seo, 'severity' => AuditIssueSeverity::Critical, 'code' => 'some_future_code']);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('On the page, 3 images have no alt text.')
            ->assertSee('Fix: Give every content image alt text')
            ->assertSee('Broken internal link (HTTP 404).')
            ->assertSee('https://shop.example.com/gone')
            ->assertSee('Internal links checked: 12, of which broken: 1.')
            ->assertSee('some_future_code')
            ->assertSee('Accessibility')
            ->assertSee('SEO');
    }

    public function test_the_health_card_shows_the_score_band_and_components(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->up()->create(['url' => 'https://shop.example.com/']);
        $audit = MonitorAudit::factory()->for($monitor)->create(['summary' => ['applicable' => true]]);
        foreach (['missing_title', 'missing_h1'] as $code) {
            MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Seo, 'severity' => AuditIssueSeverity::Critical, 'code' => $code]);
        }

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('Health score')
            ->assertSee('Availability')
            ->assertSee('Accessibility')
            ->assertSee('aria-valuenow="20"', false)
            ->assertSee('no data');
    }

    public function test_the_pause_and_resume_buttons_follow_the_state(): void
    {
        $user = User::factory()->create();
        $running = Monitor::factory()->for($user)->create();
        $paused = Monitor::factory()->for($user)->paused()->create();

        $this->actingAs($user)->get(route('monitors.show', $running))->assertSee(route('monitors.pause', $running), false)->assertDontSee(route('monitors.resume', $running), false);
        $this->actingAs($user)->get(route('monitors.show', $paused))->assertSee(route('monitors.resume', $paused), false)->assertDontSee(route('monitors.pause', $paused), false);
    }
}
