<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PruneMonitorResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00'));
    }

    private function resultDaysAgo(Monitor $monitor, int $days): MonitorCheckResult
    {
        return MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subDays($days)->subHour()]);
    }

    private function userOnPlan(SubscriptionPlan $plan): User
    {
        $user = User::factory()->create();
        Cache::memo()->put(SubscriptionPlan::planCacheKey($user->id), $plan, 3600);

        return $user;
    }

    public function test_results_older_than_the_plans_retention_are_deleted(): void
    {
        $free = Monitor::factory()->for($this->userOnPlan(SubscriptionPlan::Free))->create();
        $premium = Monitor::factory()->for($this->userOnPlan(SubscriptionPlan::Premium))->create();
        $freeOld = $this->resultDaysAgo($free, 8);
        $freeNew = $this->resultDaysAgo($free, 6);
        $premiumMid = $this->resultDaysAgo($premium, 60);
        $premiumOld = $this->resultDaysAgo($premium, 91);

        $this->artisan('monitors:prune-results')->assertSuccessful();

        $this->assertModelMissing($freeOld);
        $this->assertModelExists($freeNew);
        $this->assertModelExists($premiumMid);
        $this->assertModelMissing($premiumOld);
    }

    public function test_the_retention_also_applies_to_soft_deleted_monitors(): void
    {
        $monitor = Monitor::factory()->for($this->userOnPlan(SubscriptionPlan::Free))->create();
        $old = $this->resultDaysAgo($monitor, 10);
        $monitor->delete();

        $this->artisan('monitors:prune-results')->assertSuccessful();

        $this->assertModelMissing($old);
    }

    public function test_daily_stats_are_kept_far_longer_than_raw_results(): void
    {
        $monitor = Monitor::factory()->for($this->userOnPlan(SubscriptionPlan::Free))->create();
        $recent = MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-06-01', 'checks' => 10, 'failures' => 0, 'uptime_percent' => 100]);
        $ancient = MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2025-10-01', 'checks' => 10, 'failures' => 0, 'uptime_percent' => 100]);

        $this->artisan('monitors:prune-results')->assertSuccessful();

        $this->assertModelExists($recent);
        $this->assertModelMissing($ancient);
    }

    public function test_deletion_runs_in_batches_until_everything_old_is_gone(): void
    {
        $monitor = Monitor::factory()->for($this->userOnPlan(SubscriptionPlan::Free))->create();
        MonitorCheckResult::factory()->for($monitor)->count(12)->create(['checked_at' => now()->subDays(30)]);
        $keep = $this->resultDaysAgo($monitor, 1);

        $this->artisan('monitors:prune-results')->expectsOutputToContain('12 nyers mérés')->assertSuccessful();

        $this->assertDatabaseCount('monitor_check_results', 1);
        $this->assertModelExists($keep);
    }
}
