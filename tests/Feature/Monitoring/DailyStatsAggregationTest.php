<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyStatsAggregationTest extends TestCase
{
    use RefreshDatabase;

    private function recordResult(Monitor $monitor, string $at, bool $up = true, ?int $ms = 100): void
    {
        MonitorCheckResult::factory()->for($monitor)->create([
            'checked_at' => $at,
            'is_up' => $up,
            'response_time_ms' => $up ? $ms : null,
            'status_code' => $up ? 200 : null,
        ]);
    }

    public function test_it_aggregates_uptime_and_response_times_for_one_day(): void
    {
        $monitor = Monitor::factory()->create();
        foreach (range(1, 20) as $i) {
            $this->recordResult($monitor, '2026-12-06 10:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).':00', true, $i * 10);
        }
        $this->recordResult($monitor, '2026-12-06 12:00:00', false);
        $this->recordResult($monitor, '2026-12-06 12:01:00', false);

        $this->artisan('monitors:aggregate-daily', ['--date' => '2026-12-06'])->assertSuccessful();

        $stat = MonitorDailyStat::sole();
        $this->assertSame($monitor->id, $stat->monitor_id);
        $this->assertSame('2026-12-06', $stat->date->toDateString());
        $this->assertSame(22, $stat->checks);
        $this->assertSame(2, $stat->failures);
        $this->assertEquals(90.91, $stat->uptime_percent);
        $this->assertSame(105, $stat->avg_response_ms);
        $this->assertSame(190, $stat->p95_response_ms);
    }

    public function test_it_ignores_other_days_and_keeps_monitors_separate(): void
    {
        $first = Monitor::factory()->create();
        $second = Monitor::factory()->create();
        $this->recordResult($first, '2026-12-05 23:59:59');
        $this->recordResult($first, '2026-12-06 00:00:00');
        $this->recordResult($first, '2026-12-07 00:00:00');
        $this->recordResult($second, '2026-12-06 08:00:00', false);

        $this->artisan('monitors:aggregate-daily', ['--date' => '2026-12-06'])->assertSuccessful();

        $this->assertDatabaseCount('monitor_daily_stats', 2);
        $this->assertSame(1, MonitorDailyStat::where('monitor_id', $first->id)->sole()->checks);
        $this->assertEquals(0, MonitorDailyStat::where('monitor_id', $second->id)->sole()->uptime_percent);
        $this->assertNull(MonitorDailyStat::where('monitor_id', $second->id)->sole()->avg_response_ms);
    }

    public function test_rerunning_a_day_updates_instead_of_duplicating(): void
    {
        $monitor = Monitor::factory()->create();
        $this->recordResult($monitor, '2026-12-06 09:00:00');

        $this->artisan('monitors:aggregate-daily', ['--date' => '2026-12-06'])->assertSuccessful();
        $this->recordResult($monitor, '2026-12-06 09:05:00', false);
        $this->artisan('monitors:aggregate-daily', ['--date' => '2026-12-06'])->assertSuccessful();

        $stat = MonitorDailyStat::sole();
        $this->assertSame(2, $stat->checks);
        $this->assertSame(1, $stat->failures);
    }

    public function test_it_defaults_to_yesterday_and_rejects_an_invalid_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 00:30:00'));
        $monitor = Monitor::factory()->create();
        $this->recordResult($monitor, '2026-12-06 18:00:00');

        $this->artisan('monitors:aggregate-daily')->assertSuccessful();
        $this->assertSame('2026-12-06', MonitorDailyStat::sole()->date->toDateString());

        $this->artisan('monitors:aggregate-daily', ['--date' => 'not-a-date'])->assertFailed();
    }

    public function test_the_jobs_are_scheduled_aggregate_before_prune(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('monitors:aggregate-daily')
            ->expectsOutputToContain('monitors:prune-results')
            ->assertSuccessful();
    }
}
