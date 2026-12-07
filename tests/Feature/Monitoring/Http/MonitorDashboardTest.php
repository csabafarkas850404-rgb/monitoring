<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Services\MonitorDashboardQuery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_monitors_sees_the_empty_state_with_a_call_to_action(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('monitors.index'))
            ->assertOk()
            ->assertSee(__('monitoring.dashboard.empty_title'))
            ->assertSee(route('monitors.create'), false);
    }

    public function test_it_lists_only_the_users_own_monitors(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->create(['name' => 'Mine']);
        Monitor::factory()->create(['name' => 'Someone elses']);

        $this->actingAs($user)->get(route('monitors.index'))
            ->assertOk()
            ->assertSee('Mine')
            ->assertDontSee('Someone elses');
    }

    public function test_the_summary_counts_monitors_by_state_and_open_incidents(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->up()->count(3)->create();
        $down = Monitor::factory()->for($user)->down()->create();
        Monitor::factory()->for($user)->paused()->up()->create();
        Monitor::factory()->for($user)->create();
        MonitorIncident::factory()->for($down)->create();
        MonitorIncident::factory()->for($down)->resolved()->create();
        Monitor::factory()->up()->count(5)->create();

        $summary = app(MonitorDashboardQuery::class)->summary($user);

        $this->assertSame(['up' => 3, 'degraded' => 0, 'down' => 1, 'pending' => 1, 'paused' => 1, 'healthy' => 0, 'warning' => 0, 'critical' => 0, 'open_incidents' => 1, 'total' => 6], $summary);
    }

    public function test_the_default_order_puts_problems_first_and_paused_last(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->up()->create(['name' => 'A up']);
        Monitor::factory()->for($user)->paused()->up()->create(['name' => 'B paused']);
        Monitor::factory()->for($user)->down()->create(['name' => 'C down']);

        $names = app(MonitorDashboardQuery::class)->paginate($user, 'all', 'status', null)->pluck('name')->all();

        $this->assertSame(['C down', 'A up', 'B paused'], $names);
    }

    public function test_filters_and_search_narrow_the_list(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->up()->create(['name' => 'Shop', 'url' => 'https://shop.example.com']);
        Monitor::factory()->for($user)->down()->create(['name' => 'Blog', 'url' => 'https://blog.example.com']);
        Monitor::factory()->for($user)->paused()->create(['name' => 'Old', 'url' => 'https://old.example.com']);
        $query = app(MonitorDashboardQuery::class);

        $this->assertSame(['Blog'], $query->paginate($user, 'problems', 'name', null)->pluck('name')->all());
        $this->assertSame(['Shop'], $query->paginate($user, 'up', 'name', null)->pluck('name')->all());
        $this->assertSame(['Old'], $query->paginate($user, 'paused', 'name', null)->pluck('name')->all());
        $this->assertSame(['Shop'], $query->paginate($user, 'all', 'name', 'shop.exam')->pluck('name')->all());
        $this->assertSame([], $query->paginate($user, 'all', 'name', '100%')->pluck('name')->all());

        $this->actingAs($user)->get(route('monitors.index', ['filter' => 'problems']))->assertOk()->assertSee('Blog')->assertDontSee('Shop');
    }

    public function test_invalid_filter_and_sort_values_fall_back_to_the_defaults(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->create(['name' => 'Anything']);

        $this->actingAs($user)->get(route('monitors.index', ['filter' => 'x"><script>', 'sort' => 'drop table']))
            ->assertOk()
            ->assertSee('Anything');
    }

    public function test_it_computes_the_24h_uptime_and_sparkline_for_the_listed_monitors_only(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->up()->create();
        $other = Monitor::factory()->up()->create();
        foreach ([100, 200, 300] as $ms) {
            MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subMinutes(10), 'response_time_ms' => $ms]);
        }
        MonitorCheckResult::factory()->for($monitor)->failed()->create(['checked_at' => now()->subMinutes(5)]);
        MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subDays(2), 'response_time_ms' => 999]);
        MonitorCheckResult::factory()->for($other)->create(['checked_at' => now()->subMinutes(5)]);
        $ids = collect([$monitor->id]);

        $query = app(MonitorDashboardQuery::class);

        $this->assertSame([$monitor->id => 75.0], $query->uptimeLast24Hours($ids));
        $this->assertSame([$monitor->id => [100, 200, 300]], $query->sparklines($ids));
        $this->assertSame([], $query->sparklines(collect()));
    }

    public function test_the_sparkline_keeps_only_the_latest_points_per_monitor(): void
    {
        $monitor = Monitor::factory()->up()->create();
        foreach (range(1, 40) as $minute) {
            MonitorCheckResult::factory()->for($monitor)->create(['checked_at' => now()->subMinutes(100 - $minute), 'response_time_ms' => $minute]);
        }

        $series = app(MonitorDashboardQuery::class)->sparklines(collect([$monitor->id]))[$monitor->id];

        $this->assertCount(30, $series);
        $this->assertSame(11, $series[0]);
        $this->assertSame(40, $series[29]);
    }

    public function test_the_page_shows_status_health_and_ssl_days(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->up()->create(['name' => 'Shop']);
        $monitor->forceFill(['health_score' => 86, 'ssl_expires_at' => now()->addDays(19)->addHour()])->save();

        $this->actingAs($user)->get(route('monitors.index'))
            ->assertOk()
            ->assertSee(route('monitors.show', $monitor), false)
            ->assertSee('86')
            ->assertSee(__('monitoring.dashboard.ssl_days', ['days' => 19]));
    }

    public function test_the_list_is_loaded_without_a_query_per_monitor(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->up()->count(2)->create();
        $this->actingAs($user)->get(route('monitors.index'));

        Monitor::factory()->for($user)->up()->count(20)->create();

        $queries = 0;
        \DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->actingAs($user)->get(route('monitors.index'))->assertOk();

        $this->assertLessThan(40, $queries);
    }

    public function test_the_health_counters_group_active_scored_monitors_by_band(): void
    {
        $user = User::factory()->create();
        foreach ([100, 90, 89, 70, 69, 0] as $score) {
            Monitor::factory()->for($user)->up()->create()->forceFill(['health_score' => $score])->save();
        }
        Monitor::factory()->for($user)->paused()->create()->forceFill(['health_score' => 100])->save();
        Monitor::factory()->for($user)->up()->create();
        Monitor::factory()->up()->create()->forceFill(['health_score' => 100])->save();

        $summary = app(MonitorDashboardQuery::class)->summary($user);

        $this->assertSame([2, 2, 2], [$summary['healthy'], $summary['warning'], $summary['critical']]);
    }

    public function test_the_page_shows_the_health_score_with_its_band_label(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->up()->create(['name' => 'Shop'])->forceFill(['health_score' => 62])->save();

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.index'))
            ->assertOk()
            ->assertSee('Critical')
            ->assertSee('62');
    }
}
