<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Audit\HealthScoreCalculator;
use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Enums\HealthBand;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Models\MonitorAuditIssue;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Domain\Monitoring\Services\HealthScoreService;
use App\Domain\Monitoring\Services\MonitorStateUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HealthScoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<array{AuditIssueCategory, AuditIssueSeverity, string}>  $issues
     */
    private function audit(Monitor $monitor, array $issues, bool $applicable = true): MonitorAudit
    {
        $audit = MonitorAudit::factory()->for($monitor)->create(['summary' => ['applicable' => $applicable]]);
        foreach ($issues as [$category, $severity, $code]) {
            MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => $category, 'severity' => $severity, 'code' => $code]);
        }

        return $audit->load('issues');
    }

    public function test_a_monitor_without_any_data_scores_full_marks(): void
    {
        $score = app(HealthScoreCalculator::class)->calculate(Monitor::factory()->up()->create(), null);

        $this->assertSame(100, $score->total);
        $this->assertSame(['availability' => 100, 'certificate' => null, 'technical' => null, 'seo' => null, 'accessibility' => null], $score->components);
        $this->assertSame(HealthBand::Healthy, $score->band());
    }

    public function test_a_down_monitor_has_zero_availability(): void
    {
        $score = app(HealthScoreCalculator::class)->calculate(Monitor::factory()->down()->create(), null);

        $this->assertSame(0, $score->components['availability']);
        $this->assertSame(0, $score->total);
        $this->assertSame(HealthBand::Critical, $score->band());
    }

    public function test_availability_follows_the_seven_day_uptime(): void
    {
        $monitor = Monitor::factory()->up()->create();
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => now()->subDay()->toDateString(), 'checks' => 100, 'failures' => 20, 'uptime_percent' => 80]);

        $this->assertSame(80, app(HealthScoreCalculator::class)->calculate($monitor, null)->components['availability']);
    }

    public function test_certificate_score_averages_ssl_and_domain_expiry(): void
    {
        $monitor = Monitor::factory()->up()->create(['url' => 'https://example.com/']);
        $monitor->forceFill(['ssl_expires_at' => now()->addDays(5), 'domain_expires_at' => now()->addDays(200)])->save();

        $score = app(HealthScoreCalculator::class)->calculate($monitor, null);

        // SSL 5 nap = 40, domain = 100 -> 70; összesen (100*30 + 70*20) / 50 = 88
        $this->assertSame(70, $score->components['certificate']);
        $this->assertSame(88, $score->total);
        $this->assertSame(HealthBand::Warning, $score->band());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function expiryBands(): array
    {
        return ['expired' => [-1, 0], 'under a week' => [6, 40], 'under two weeks' => [13, 60], 'under a month' => [29, 80], 'comfortable' => [30, 100]];
    }

    #[DataProvider('expiryBands')]
    public function test_expiry_bands(int $daysLeft, int $expected): void
    {
        $monitor = Monitor::factory()->up()->create(['url' => 'https://example.com/']);
        $monitor->forceFill(['ssl_expires_at' => now()->addDays($daysLeft)->addHour()])->save();

        $this->assertSame($expected, app(HealthScoreCalculator::class)->calculate($monitor, null)->components['certificate']);
    }

    public function test_audit_issues_reduce_their_own_category_by_severity(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $audit = $this->audit($monitor, [
            [AuditIssueCategory::Seo, AuditIssueSeverity::Critical, 'missing_title'],
            [AuditIssueCategory::Seo, AuditIssueSeverity::Warning, 'missing_h1'],
            [AuditIssueCategory::Accessibility, AuditIssueSeverity::Info, 'heading_order_skipped'],
            [AuditIssueCategory::Technical, AuditIssueSeverity::Warning, 'mixed_content'],
            [AuditIssueCategory::Links, AuditIssueSeverity::Warning, 'broken_link'],
        ]);

        $components = app(HealthScoreCalculator::class)->calculate($monitor, $audit)->components;

        $this->assertSame(45, $components['seo']);
        $this->assertSame(95, $components['accessibility']);
        $this->assertSame(70, $components['technical']);
    }

    public function test_a_category_never_goes_below_zero_and_the_total_is_the_weighted_average(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $audit = $this->audit($monitor, array_map(fn (string $code): array => [AuditIssueCategory::Seo, AuditIssueSeverity::Critical, $code], ['missing_title', 'missing_h1', 'noindex', 'robots_txt_blocks_all', 'missing_canonical']));

        $score = app(HealthScoreCalculator::class)->calculate($monitor, $audit);

        $this->assertSame(0, $score->components['seo']);
        // availability 100 (30), technical 100 (15), seo 0 (20), accessibility 100 (15): 6000 / 80
        $this->assertSame(75, $score->total);
    }

    public function test_a_not_applicable_audit_leaves_the_audit_components_out(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $audit = $this->audit($monitor, [[AuditIssueCategory::Technical, AuditIssueSeverity::Info, 'not_html_page']], applicable: false);

        $score = app(HealthScoreCalculator::class)->calculate($monitor, $audit);

        $this->assertNull($score->components['seo']);
        $this->assertNull($score->components['technical']);
        $this->assertSame(100, $score->total);
    }

    public function test_the_bands_use_the_90_and_70_thresholds(): void
    {
        $this->assertSame(HealthBand::Healthy, HealthBand::fromScore(90));
        $this->assertSame(HealthBand::Warning, HealthBand::fromScore(89));
        $this->assertSame(HealthBand::Warning, HealthBand::fromScore(70));
        $this->assertSame(HealthBand::Critical, HealthBand::fromScore(69));
        $this->assertSame(HealthBand::Critical, HealthBand::fromScore(0));
    }

    public function test_the_service_stores_the_score_on_the_monitor_and_the_latest_audit(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $audit = $this->audit($monitor, [[AuditIssueCategory::Seo, AuditIssueSeverity::Critical, 'missing_title']]);

        $score = app(HealthScoreService::class)->refresh($monitor);

        $this->assertSame($score->total, $monitor->fresh()->health_score);
        $this->assertSame($score->total, $audit->fresh()->score);
    }

    public function test_going_down_and_recovering_refresh_the_score_without_waiting_for_an_audit(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $updater = app(MonitorStateUpdater::class);

        $updater->apply($monitor->fresh(), CheckOutcome::failed('timeout'));
        $updater->apply($monitor->fresh(), CheckOutcome::failed('timeout'));
        $this->assertSame(0, $monitor->fresh()->health_score);

        $updater->apply($monitor->fresh(), CheckOutcome::passed());
        $this->assertSame(100, $monitor->fresh()->health_score);
    }

    public function test_the_same_issue_on_many_pages_counts_once_but_every_broken_link_counts(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $audit = MonitorAudit::factory()->for($monitor)->create(['summary' => ['applicable' => true]]);
        foreach (['/a', '/b', '/c', '/d'] as $path) {
            MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Seo, 'severity' => AuditIssueSeverity::Critical, 'code' => 'missing_title', 'url' => 'https://example.com'.$path]);
            MonitorAuditIssue::factory()->for($audit, 'audit')->create(['category' => AuditIssueCategory::Links, 'severity' => AuditIssueSeverity::Warning, 'code' => 'broken_link', 'url' => 'https://example.com/gone'.$path]);
        }

        $components = app(HealthScoreCalculator::class)->calculate($monitor, $audit->load('issues'))->components;

        $this->assertSame(60, $components['seo']);
        $this->assertSame(40, $components['technical']);
    }
}
