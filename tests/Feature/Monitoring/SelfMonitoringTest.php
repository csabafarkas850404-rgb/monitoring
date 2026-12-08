<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Jobs\SelfMonitoringHeartbeatJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Notifications\SelfMonitoringAlertNotification;
use App\Domain\Monitoring\Services\SelfMonitor;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SelfMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->travelTo(now()->startOfSecond());
    }

    private function monitor(): SelfMonitor
    {
        return app(SelfMonitor::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::Superadmin])->save();

        return $admin;
    }

    public function test_it_is_unhealthy_until_both_heartbeats_were_seen(): void
    {
        $this->assertSame(['scheduler', 'worker'], $this->monitor()->status()['problems']);

        $this->monitor()->recordSchedulerBeat();
        $this->monitor()->recordWorkerBeat(now()->getTimestamp());

        $this->assertTrue($this->monitor()->status()['healthy']);
    }

    public function test_stale_heartbeats_and_a_large_queue_lag_are_reported(): void
    {
        $this->monitor()->recordSchedulerBeat();
        $this->monitor()->recordWorkerBeat(now()->subSeconds(150)->getTimestamp());

        $status = $this->monitor()->status();
        $this->assertSame(['queue_lag'], $status['problems']);
        $this->assertSame(150, $status['queue_lag']);

        $this->travel(4)->minutes();
        $this->assertSame(['scheduler', 'worker'], $this->monitor()->status()['problems']);
    }

    public function test_monitors_that_are_overdue_for_minutes_are_reported_but_paused_ones_are_not(): void
    {
        $this->monitor()->recordSchedulerBeat();
        $this->monitor()->recordWorkerBeat(now()->getTimestamp());
        Monitor::factory()->create(['next_check_at' => now()->subMinutes(2)]);
        Monitor::factory()->create(['next_check_at' => now()->subMinutes(30), 'is_paused' => true]);

        $this->assertTrue($this->monitor()->status()['healthy']);

        Monitor::factory()->create(['next_check_at' => now()->subMinutes(10)]);

        $status = $this->monitor()->status();
        $this->assertSame(['overdue'], $status['problems']);
        $this->assertSame(1, $status['overdue_monitors']);
    }

    public function test_the_health_endpoint_answers_200_when_healthy_and_503_otherwise(): void
    {
        $this->getJson(route('health.monitoring'))->assertStatus(503)->assertJsonPath('status', 'degraded')->assertHeader('Cache-Control', 'no-store, private');

        $this->monitor()->recordSchedulerBeat();
        $this->monitor()->recordWorkerBeat(now()->getTimestamp());

        $this->getJson(route('health.monitoring'))->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('problems', []);
    }

    public function test_the_command_records_the_scheduler_beat_and_queues_a_worker_heartbeat(): void
    {
        Queue::fake();

        $this->artisan('monitors:self-check')->assertSuccessful();

        Queue::assertPushedOn('checks', SelfMonitoringHeartbeatJob::class);
        $this->assertSame(0, $this->monitor()->status()['scheduler_age']);
    }

    public function test_the_heartbeat_job_records_the_lag_when_the_worker_runs_it(): void
    {
        (new SelfMonitoringHeartbeatJob(now()->subSeconds(7)->getTimestamp()))->handle($this->monitor());

        $status = $this->monitor()->status();
        $this->assertSame(7, $status['queue_lag']);
        $this->assertSame(0, $status['worker_age']);
    }

    public function test_a_problem_alerts_the_superadmins_once_then_repeats_after_half_an_hour_and_announces_recovery(): void
    {
        Queue::fake();
        Notification::fake();
        $admin = $this->admin();
        $user = User::factory()->create();

        // Az első futás: a worker még nem jelzett, ezért hiba.
        $this->artisan('monitors:self-check')->assertSuccessful();
        Notification::assertSentTo($admin, SelfMonitoringAlertNotification::class, fn ($n) => $n->problems === ['worker']);
        Notification::assertNotSentTo($user, SelfMonitoringAlertNotification::class);

        $this->travel(5)->minutes();
        $this->monitor()->recordWorkerBeat(now()->getTimestamp());
        $this->monitor()->recordSchedulerBeat();
        $this->travel(1)->minutes();
        // A scheduler és a worker életjele is friss: helyreállt, erről egy külön levél megy.
        $this->monitor()->recordWorkerBeat(now()->getTimestamp());
        $this->artisan('monitors:self-check')->assertSuccessful();
        Notification::assertSentToTimes($admin, SelfMonitoringAlertNotification::class, 2);
        Notification::assertSentTo($admin, SelfMonitoringAlertNotification::class, fn ($n) => $n->problems === []);

        // Újra hiba (a worker nem jelez): új riasztás, de a tartós hiba 30 percig nem küld többet.
        $this->travel(10)->minutes();
        $this->artisan('monitors:self-check')->assertSuccessful();
        $this->travel(5)->minutes();
        $this->artisan('monitors:self-check')->assertSuccessful();
        Notification::assertSentToTimes($admin, SelfMonitoringAlertNotification::class, 3);

        $this->travel(31)->minutes();
        $this->artisan('monitors:self-check')->assertSuccessful();
        Notification::assertSentToTimes($admin, SelfMonitoringAlertNotification::class, 4);
    }

    public function test_the_alert_mail_describes_the_problems(): void
    {
        $mail = (new SelfMonitoringAlertNotification(['queue_lag', 'overdue'], ['queue_lag' => 200, 'overdue_monitors' => 3]))->toMail($this->admin());
        $html = (string) $mail->render();

        $this->assertStringContainsString('200', $html);
        $this->assertStringContainsString('3', $html);
    }
}
