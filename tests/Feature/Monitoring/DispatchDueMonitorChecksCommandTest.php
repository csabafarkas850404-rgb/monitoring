<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\TestCase;

class DispatchDueMonitorChecksCommandTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    public function test_it_dispatches_only_due_active_monitors_to_the_checks_queue(): void
    {
        Queue::fake();
        $due = Monitor::factory()->dueForCheck()->create();
        $neverChecked = Monitor::factory()->create(['next_check_at' => null]);
        Monitor::factory()->create(['next_check_at' => now()->addMinutes(3)]);
        Monitor::factory()->paused()->dueForCheck()->create();
        Monitor::factory()->dueForCheck()->create()->delete();

        $this->artisan('monitors:dispatch-due')->expectsOutput('2 ellenőrzés kiküldve.')->assertSuccessful();

        Queue::assertPushed(RunMonitorCheckJob::class, 2);
        Queue::assertPushedOn('checks', RunMonitorCheckJob::class, fn (RunMonitorCheckJob $job): bool => $job->monitorId === $due->id);
        Queue::assertPushed(RunMonitorCheckJob::class, fn (RunMonitorCheckJob $job): bool => $job->monitorId === $neverChecked->id);
    }

    public function test_it_advances_the_next_check_so_a_second_run_dispatches_nothing(): void
    {
        Queue::fake();
        $monitor = Monitor::factory()->for($this->userOn(SubscriptionPlan::Premium))->dueForCheck()->create(['check_interval_seconds' => 60]);

        $this->artisan('monitors:dispatch-due')->assertSuccessful();
        $this->artisan('monitors:dispatch-due')->assertSuccessful();

        Queue::assertPushed(RunMonitorCheckJob::class, 1);
        $next = $monitor->fresh()->next_check_at;
        $this->assertGreaterThanOrEqual(now()->addSeconds(59)->timestamp, $next->timestamp);
        $this->assertLessThanOrEqual(now()->addSeconds(72)->timestamp, $next->timestamp);
    }

    public function test_the_command_is_scheduled_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('monitors:dispatch-due')->assertSuccessful();
    }

    public function test_the_job_is_unique_per_monitor_and_tolerates_a_deleted_monitor(): void
    {
        $job = new RunMonitorCheckJob(424242);

        $this->assertSame('424242', $job->uniqueId());
        $this->assertSame('checks', $job->queue);

        $job->handle(app(MonitorCheckRunner::class));
        $this->assertDatabaseCount('monitor_check_results', 0);
    }
}
