<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Audit\MonitorAuditRunner;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Jobs\RunMonitorAuditJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class DispatchDueMonitorAuditsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function userOnPlan(SubscriptionPlan $plan): User
    {
        $user = User::factory()->create();
        Cache::memo()->put(SubscriptionPlan::planCacheKey($user->id), $plan, 3600);

        return $user;
    }

    private function auditedDaysAgo(Monitor $monitor, int $days): void
    {
        MonitorAudit::factory()->for($monitor)->create(['ran_at' => now()->subDays($days)->subMinutes(5)]);
    }

    public function test_it_audits_monitors_that_were_never_audited_and_respects_the_plan_interval(): void
    {
        Queue::fake();
        $free = $this->userOnPlan(SubscriptionPlan::Free);
        $premium = $this->userOnPlan(SubscriptionPlan::Premium);
        $neverAudited = Monitor::factory()->for($free)->create();
        $freeRecent = Monitor::factory()->for($free)->create();
        $this->auditedDaysAgo($freeRecent, 3);
        $freeDue = Monitor::factory()->for($free)->create();
        $this->auditedDaysAgo($freeDue, 8);
        $premiumDue = Monitor::factory()->for($premium)->create();
        $this->auditedDaysAgo($premiumDue, 2);
        $premiumRecent = Monitor::factory()->for($premium)->create();
        MonitorAudit::factory()->for($premiumRecent)->create(['ran_at' => now()->subHours(3)]);

        $this->artisan('monitors:audit-due')->expectsOutput('3 audit kiküldve.')->assertSuccessful();

        $dispatched = [];
        Queue::assertPushed(RunMonitorAuditJob::class, function (RunMonitorAuditJob $job) use (&$dispatched): bool {
            $dispatched[] = $job->monitorId;

            return true;
        });
        $this->assertEqualsCanonicalizing([$neverAudited->id, $freeDue->id, $premiumDue->id], $dispatched);
        Queue::assertPushedOn('checks', RunMonitorAuditJob::class);
    }

    public function test_paused_tcp_and_deleted_monitors_are_skipped(): void
    {
        Queue::fake();
        Monitor::factory()->paused()->create();
        Monitor::factory()->tcpPort()->create();
        Monitor::factory()->create()->delete();

        $this->artisan('monitors:audit-due')->expectsOutput('0 audit kiküldve.')->assertSuccessful();

        Queue::assertNotPushed(RunMonitorAuditJob::class);
    }

    public function test_it_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('monitors:audit-due')->assertSuccessful();
    }

    public function test_the_job_skips_paused_or_deleted_monitors_and_is_unique_per_monitor(): void
    {
        $job = new RunMonitorAuditJob(1);
        $this->assertSame('audit-1', $job->uniqueId());
        $this->assertSame('checks', $job->queue);

        $paused = Monitor::factory()->paused()->create();
        (new RunMonitorAuditJob($paused->id))->handle(app(MonitorAuditRunner::class));
        (new RunMonitorAuditJob(999999))->handle(app(MonitorAuditRunner::class));

        $this->assertDatabaseCount('monitor_audits', 0);
    }

    public function test_creating_a_monitor_queues_the_first_audit_for_url_monitors_only(): void
    {
        Queue::fake();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34'], 'db.example.com' => ['93.184.216.35']]));
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('monitors.store'), ['name' => 'Web', 'type' => 'http', 'url' => 'https://example.com/', 'check_interval_seconds' => 300]);
        $this->actingAs($user)->post(route('monitors.store'), ['name' => 'DB', 'type' => 'tcp_port', 'host' => 'db.example.com', 'port' => 5432, 'check_interval_seconds' => 300]);

        Queue::assertPushed(RunMonitorAuditJob::class, 1);
    }
}
