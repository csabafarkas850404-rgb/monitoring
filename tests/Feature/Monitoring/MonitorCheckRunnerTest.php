<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;
use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Events\MonitorRecovered;
use App\Domain\Monitoring\Events\MonitorWentDown;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\Support\Monitoring\FakeTlsCertificateFetcher;
use Tests\TestCase;

class MonitorCheckRunnerTest extends TestCase
{
    use RefreshDatabase;

    private int $responseStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => fn () => Http::response('', $this->responseStatus)]);
        Event::fake([MonitorWentDown::class, MonitorRecovered::class]);
    }

    private function monitor(): Monitor
    {
        return Monitor::factory()->create(['url' => 'http://example.com/health']);
    }

    private function respondWith(int $status): void
    {
        $this->responseStatus = $status;
    }

    private function check(Monitor $monitor): Monitor
    {
        app(MonitorCheckRunner::class)->run($monitor->fresh());

        return $monitor->fresh();
    }

    public function test_a_successful_check_stores_the_result_and_marks_the_monitor_up(): void
    {
        $this->respondWith(200);
        $monitor = $this->monitor();

        $monitor = $this->check($monitor);

        $this->assertSame(MonitorStatus::Up, $monitor->status);
        $this->assertNotNull($monitor->last_checked_at);
        $result = MonitorCheckResult::sole();
        $this->assertTrue($result->is_up);
        $this->assertSame(200, $result->status_code);
        $this->assertNotNull($result->response_time_ms);
        Event::assertNotDispatched(MonitorWentDown::class);
    }

    public function test_a_single_failure_only_degrades_the_monitor(): void
    {
        $this->respondWith(500);

        $monitor = $this->check($this->monitor());

        $this->assertSame(MonitorStatus::Degraded, $monitor->status);
        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertDatabaseCount('monitor_incidents', 0);
        Event::assertNotDispatched(MonitorWentDown::class);
        $this->assertSame('unexpected_status: 500', MonitorCheckResult::sole()->error);
    }

    public function test_two_consecutive_failures_open_one_incident_and_dispatch_one_event(): void
    {
        $this->respondWith(503);
        $monitor = $this->monitor();

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00'));
        $this->check($monitor);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:01:00'));
        $monitor = $this->check($monitor);

        $this->assertSame(MonitorStatus::Down, $monitor->status);
        $incident = $monitor->incidents()->sole();
        $this->assertTrue($incident->isOpen());
        $this->assertSame('unexpected_status', $incident->cause);
        $this->assertSame('unexpected_status: 503', $incident->last_error);
        $this->assertSame('2026-12-07 10:00:00', $incident->started_at->format('Y-m-d H:i:s'));
        Event::assertDispatchedTimes(MonitorWentDown::class, 1);
    }

    public function test_further_failures_keep_the_same_incident_without_new_events(): void
    {
        $this->respondWith(503);
        $monitor = $this->monitor();

        foreach (range(1, 5) as $ignored) {
            $monitor = $this->check($monitor);
        }

        $this->assertSame(5, $monitor->consecutive_failures);
        $this->assertDatabaseCount('monitor_incidents', 1);
        Event::assertDispatchedTimes(MonitorWentDown::class, 1);
    }

    public function test_the_first_success_resolves_the_incident_and_dispatches_recovery(): void
    {
        $monitor = $this->monitor();
        $this->respondWith(503);
        $this->check($monitor);
        $this->check($monitor);

        $this->respondWith(200);
        $monitor = $this->check($monitor);

        $this->assertSame(MonitorStatus::Up, $monitor->status);
        $this->assertSame(0, $monitor->consecutive_failures);
        $this->assertFalse($monitor->incidents()->sole()->isOpen());
        Event::assertDispatchedTimes(MonitorRecovered::class, 1);
    }

    public function test_a_success_between_failures_resets_the_flapping_counter(): void
    {
        $monitor = $this->monitor();

        $this->respondWith(503);
        $this->check($monitor);
        $this->respondWith(200);
        $this->check($monitor);
        $this->respondWith(503);
        $monitor = $this->check($monitor);

        $this->assertSame(MonitorStatus::Degraded, $monitor->status);
        $this->assertSame(1, $monitor->consecutive_failures);
        Event::assertNotDispatched(MonitorWentDown::class);
    }

    public function test_a_paused_monitor_is_not_checked(): void
    {
        $monitor = Monitor::factory()->paused()->create(['url' => 'http://example.com/']);

        $this->check($monitor);

        $this->assertDatabaseCount('monitor_check_results', 0);
        Http::assertNothingSent();
    }

    public function test_the_ssl_check_runs_at_most_once_per_interval_and_records_the_expiry(): void
    {
        $this->respondWith(200);
        $fetcher = new FakeTlsCertificateFetcher(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->addDays(80)->timestamp, ['example.com']));
        $this->app->instance(TlsCertificateFetcher::class, $fetcher);
        $monitor = Monitor::factory()->create(['url' => 'https://example.com/']);

        $monitor = $this->check($monitor);
        $this->check($monitor);

        $this->assertSame(1, $fetcher->calls);
        $this->assertNotNull($monitor->ssl_expires_at);
        $this->assertEqualsWithDelta(80, now()->diffInDays($monitor->ssl_expires_at), 1);
    }

    public function test_a_failing_secondary_check_does_not_change_the_monitor_state(): void
    {
        $this->respondWith(200);
        $this->app->instance(TlsCertificateFetcher::class, new FakeTlsCertificateFetcher(FakeTlsCertificateFetcher::certificate(CarbonImmutable::now()->subDay()->timestamp, ['example.com'])));
        $monitor = Monitor::factory()->create(['url' => 'https://example.com/']);

        $monitor = $this->check($monitor);

        $this->assertSame(MonitorStatus::Up, $monitor->status);
    }
}
