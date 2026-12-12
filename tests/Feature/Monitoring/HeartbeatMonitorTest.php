<?php

namespace Tests\Feature\Monitoring;

use App\Enums\MonitorStatus;
use App\Enums\MonitorType;
use App\Events\MonitorRecovered;
use App\Events\MonitorWentDown;
use App\Jobs\RunMonitorCheckJob;
use App\Models\Monitor;
use App\Models\MonitorCheckResult;
use App\Models\User;
use App\Services\MonitorCheckRunner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HeartbeatMonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00'));
    }

    private function heartbeat(array $attributes = []): Monitor
    {
        return Monitor::factory()->heartbeat()->create($attributes);
    }

    private function cycle(Monitor $monitor): Monitor
    {
        app(MonitorCheckRunner::class)->run($monitor->fresh());

        return $monitor->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['name' => 'Nightly backup', 'type' => 'heartbeat', 'heartbeat_period_minutes' => 1440, 'check_interval_seconds' => 300, ...$overrides];
    }

    public function test_a_heartbeat_monitor_can_be_created_without_a_target_address(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('monitors.store'), $this->payload())->assertRedirect();

        $monitor = Monitor::firstOrFail();
        $this->assertSame(MonitorType::Heartbeat, $monitor->type);
        $this->assertNull($monitor->url);
        $this->assertSame(1440, $monitor->heartbeat_period_minutes);
        $this->assertSame(5, $monitor->heartbeat_grace_minutes);
        $this->assertSame(40, strlen((string) $monitor->heartbeat_token));
        $this->assertNull($monitor->last_ping_at);
        $this->assertSame(route('heartbeat.ping', $monitor->heartbeat_token), $monitor->heartbeatPingUrl());
    }

    public function test_the_expected_period_is_required_and_bounded(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('monitors.store'), $this->payload(['heartbeat_period_minutes' => '']))->assertSessionHasErrors('heartbeat_period_minutes');
        $this->post(route('monitors.store'), $this->payload(['heartbeat_period_minutes' => 0]))->assertSessionHasErrors('heartbeat_period_minutes');
        $this->post(route('monitors.store'), $this->payload(['heartbeat_period_minutes' => 10081]))->assertSessionHasErrors('heartbeat_period_minutes');
        $this->post(route('monitors.store'), $this->payload(['heartbeat_grace_minutes' => -1]))->assertSessionHasErrors('heartbeat_grace_minutes');

        $this->assertSame(0, Monitor::count());
    }

    public function test_a_ping_records_the_time_without_a_session_and_accepts_get_and_post(): void
    {
        Queue::fake();
        $monitor = $this->heartbeat();
        $url = route('heartbeat.ping', $monitor->heartbeat_token);

        $this->get($url)->assertOk()->assertSee('OK')->assertHeaderMissing('Set-Cookie');
        $this->assertTrue($monitor->fresh()->last_ping_at->equalTo(now()));

        $this->travel(10)->minutes();
        $this->post($url)->assertOk();
        $this->assertTrue($monitor->fresh()->last_ping_at->equalTo(now()));
    }

    public function test_unknown_or_malformed_tokens_are_not_found(): void
    {
        $this->heartbeat();

        $this->get(route('heartbeat.ping', str_repeat('a', 40)))->assertNotFound();
        $this->get('/ping/short')->assertNotFound();
    }

    public function test_a_deleted_heartbeat_monitor_no_longer_accepts_pings(): void
    {
        $monitor = $this->heartbeat();
        $monitor->delete();

        $this->get(route('heartbeat.ping', $monitor->heartbeat_token))->assertNotFound();
    }

    public function test_a_monitor_that_is_not_up_is_evaluated_right_after_a_ping(): void
    {
        Queue::fake();
        $monitor = $this->heartbeat(['status' => MonitorStatus::Down]);

        $this->get(route('heartbeat.ping', $monitor->heartbeat_token))->assertOk();

        Queue::assertPushed(RunMonitorCheckJob::class, fn (RunMonitorCheckJob $job): bool => $job->monitorId === $monitor->id);
    }

    public function test_pings_for_a_healthy_or_paused_monitor_do_not_dispatch_a_check(): void
    {
        Queue::fake();
        $up = $this->heartbeat(['status' => MonitorStatus::Up]);
        $paused = $this->heartbeat(['status' => MonitorStatus::Down, 'is_paused' => true]);

        $this->get(route('heartbeat.ping', $up->heartbeat_token))->assertOk();
        $this->get(route('heartbeat.ping', $paused->heartbeat_token))->assertOk();

        Queue::assertNotPushed(RunMonitorCheckJob::class);
    }

    public function test_a_new_monitor_stays_pending_until_the_first_ping_is_overdue(): void
    {
        $monitor = $this->heartbeat();

        $monitor = $this->cycle($monitor);

        $this->assertSame(MonitorStatus::Pending, $monitor->status);
        $this->assertSame(0, MonitorCheckResult::count());
    }

    public function test_a_missed_heartbeat_takes_the_monitor_down_and_a_ping_recovers_it(): void
    {
        Event::fake([MonitorWentDown::class, MonitorRecovered::class]);
        Queue::fake();
        $monitor = $this->heartbeat();

        // Az első jelzés megérkezik: a monitor "up".
        $this->get(route('heartbeat.ping', $monitor->heartbeat_token));
        $this->assertSame(MonitorStatus::Up, $this->cycle($monitor)->status);

        // Az időköz + a türelmi idő (65 perc) lejárta után az első hibánál "degraded", a másodiknál "down".
        $this->travel(66)->minutes();
        $this->assertSame(MonitorStatus::Degraded, $this->cycle($monitor)->status);
        $this->travel(5)->minutes();
        $monitor = $this->cycle($monitor);
        $this->assertSame(MonitorStatus::Down, $monitor->status);
        $this->assertSame('heartbeat_missed', explode(':', (string) $monitor->incidents()->firstOrFail()->last_error)[0]);
        Event::assertDispatched(MonitorWentDown::class);

        // Új jelzés után a következő értékelés helyreállítja.
        $this->get(route('heartbeat.ping', $monitor->heartbeat_token));
        $this->assertSame(MonitorStatus::Up, $this->cycle($monitor)->status);
        Event::assertDispatched(MonitorRecovered::class);
    }

    public function test_the_grace_period_delays_the_failure(): void
    {
        $monitor = $this->heartbeat(['heartbeat_period_minutes' => 60, 'heartbeat_grace_minutes' => 30, 'last_ping_at' => now(), 'status' => MonitorStatus::Up]);

        $this->travel(80)->minutes();

        $this->assertSame(MonitorStatus::Up, $this->cycle($monitor)->status);

        $this->travel(11)->minutes();

        $this->assertSame(MonitorStatus::Degraded, $this->cycle($monitor)->status);
    }

    public function test_only_the_owner_can_regenerate_the_token(): void
    {
        $owner = User::factory()->create();
        $monitor = $this->heartbeat(['user_id' => $owner->id]);
        $old = $monitor->heartbeat_token;

        $this->actingAs(User::factory()->create())->post(route('monitors.heartbeat-token', $monitor))->assertForbidden();
        $this->assertSame($old, $monitor->fresh()->heartbeat_token);

        $this->actingAs($owner)->post(route('monitors.heartbeat-token', $monitor))->assertRedirect();
        $this->assertNotSame($old, $monitor->fresh()->heartbeat_token);
        $this->get(route('heartbeat.ping', $old))->assertNotFound();
    }

    public function test_the_token_cannot_be_regenerated_for_other_monitor_types(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();

        $this->actingAs($user)->post(route('monitors.heartbeat-token', $monitor))->assertNotFound();
    }

    public function test_the_detail_page_shows_the_ping_url_and_examples_only_to_the_owner(): void
    {
        $owner = User::factory()->create();
        $monitor = $this->heartbeat(['user_id' => $owner->id]);

        $this->actingAs($owner)->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee($monitor->heartbeatPingUrl(), false)
            ->assertSee('pingOnSuccess', false);

        $this->actingAs(User::factory()->create())->get(route('monitors.show', $monitor))->assertForbidden();
    }

    public function test_resuming_a_paused_heartbeat_monitor_restarts_the_clock(): void
    {
        $owner = User::factory()->create();
        $monitor = $this->heartbeat(['user_id' => $owner->id, 'is_paused' => true, 'last_ping_at' => now()->subDays(3)]);

        $this->actingAs($owner)->post(route('monitors.resume', $monitor))->assertRedirect();

        $this->assertTrue($monitor->fresh()->last_ping_at->equalTo(now()));
    }

    public function test_changing_the_type_creates_or_drops_the_token(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $http = Monitor::factory()->for($owner)->create(['url' => 'https://example.com']);

        $this->actingAs($owner)->patch(route('monitors.update', $http), $this->payload())->assertRedirect();
        $monitor = $http->fresh();
        $this->assertSame(MonitorType::Heartbeat, $monitor->type);
        $this->assertNotNull($monitor->heartbeat_token);
        $this->assertTrue($monitor->last_ping_at->equalTo(now()));

        $this->actingAs($owner)->patch(route('monitors.update', $monitor), ['name' => 'Site', 'type' => 'http', 'url' => 'https://example.com', 'check_interval_seconds' => 300])->assertRedirect();
        $monitor = $monitor->fresh();
        $this->assertNull($monitor->heartbeat_token);
        $this->assertNull($monitor->last_ping_at);
        $this->assertNull($monitor->heartbeat_period_minutes);
    }
}
