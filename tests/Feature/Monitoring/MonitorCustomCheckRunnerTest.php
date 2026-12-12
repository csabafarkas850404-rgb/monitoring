<?php

namespace Tests\Feature\Monitoring;

use App\Contracts\HostResolver;
use App\Enums\MonitorStatus;
use App\Enums\SubscriptionPlan;
use App\Events\MonitorCheckRecovered;
use App\Events\MonitorCheckWentDown;
use App\Models\DynamoUserNotification;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use App\Notifications\MonitorCheckDownNotification;
use App\Notifications\MonitorCheckRecoveredNotification;
use App\Services\MonitorCheckRunner;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorCustomCheckRunnerTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private int $siteStatus = 200;

    private int $dbStatus = 200;

    /** @var list<string> */
    private array $bellTypes = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
        Http::fake([
            'example.com/health/*' => fn () => Http::response('', $this->dbStatus),
            'example.com/*' => fn () => Http::response('', $this->siteStatus),
        ]);
    }

    private function monitorWithCheck(?User $user = null): array
    {
        $monitor = Monitor::factory()->for($user ?? User::factory()->create())->create(['url' => 'http://example.com/']);
        $check = MonitorCheck::factory()->for($monitor)->create(['path' => '/health/db']);

        return [$monitor, $check];
    }

    private function runCycle(Monitor $monitor): void
    {
        app(MonitorCheckRunner::class)->run($monitor->fresh());
    }

    public function test_the_custom_checks_run_after_a_passing_primary_check_with_the_token(): void
    {
        [$monitor, $check] = $this->monitorWithCheck();

        $this->runCycle($monitor);

        $check->refresh();
        $this->assertSame(MonitorStatus::Up, $check->status);
        $this->assertSame(200, $check->last_status_code);
        $this->assertNotNull($check->last_checked_at);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://example.com/health/db'
            && $request->header(MonitorCheck::TOKEN_HEADER) === [$check->token]);
    }

    public function test_the_custom_checks_do_not_run_while_the_website_itself_is_down(): void
    {
        [$monitor, $check] = $this->monitorWithCheck();
        $this->siteStatus = 503;

        $this->runCycle($monitor);

        $this->assertSame(MonitorStatus::Pending, $check->fresh()->status);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/health/'));
    }

    public function test_only_the_checks_within_the_plan_limit_run(): void
    {
        $user = $this->userOn(SubscriptionPlan::Free);
        [$monitor, $first] = $this->monitorWithCheck($user);
        $second = MonitorCheck::factory()->for($monitor)->create(['path' => '/health/redis']);

        $this->runCycle($monitor);

        $this->assertSame(MonitorStatus::Up, $first->fresh()->status);
        $this->assertSame(MonitorStatus::Pending, $second->fresh()->status);
    }

    public function test_a_check_goes_down_after_two_failures_and_recovers_after_the_first_success(): void
    {
        Event::fake([MonitorCheckWentDown::class, MonitorCheckRecovered::class]);
        [$monitor, $check] = $this->monitorWithCheck();
        $this->dbStatus = 503;

        $this->runCycle($monitor);
        $this->assertSame(MonitorStatus::Degraded, $check->fresh()->status);
        Event::assertNotDispatched(MonitorCheckWentDown::class);

        $this->runCycle($monitor);
        $this->assertSame(MonitorStatus::Down, $check->fresh()->status);
        $this->assertSame('unexpected_status: 503', $check->fresh()->last_error);
        Event::assertDispatchedTimes(MonitorCheckWentDown::class, 1);

        $this->runCycle($monitor);
        Event::assertDispatchedTimes(MonitorCheckWentDown::class, 1);

        $this->dbStatus = 200;
        $this->runCycle($monitor);
        $this->assertSame(MonitorStatus::Up, $check->fresh()->status);
        $this->assertNull($check->fresh()->failing_since);
        Event::assertDispatchedTimes(MonitorCheckRecovered::class, 1);
    }

    public function test_a_check_failure_does_not_change_the_monitor_status(): void
    {
        [$monitor] = $this->monitorWithCheck();
        $this->dbStatus = 503;

        $this->runCycle($monitor);
        $this->runCycle($monitor);

        $this->assertSame(MonitorStatus::Up, $monitor->fresh()->status);
        $this->assertSame(0, $monitor->fresh()->incidents()->count());
    }

    public function test_the_owner_is_alerted_when_a_check_goes_down_and_recovers(): void
    {
        Notification::fake();
        $this->mock(UserNotificationService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendToUser')->andReturnUsing(function (User $user, string $type): DynamoUserNotification {
                $this->bellTypes[] = $type;

                return new DynamoUserNotification;
            });
        });
        $owner = User::factory()->create();
        [$monitor, $check] = $this->monitorWithCheck($owner);
        $this->dbStatus = 503;

        $this->runCycle($monitor);
        $this->runCycle($monitor);

        Notification::assertSentToTimes($owner, MonitorCheckDownNotification::class, 1);

        $this->dbStatus = 200;
        $this->runCycle($monitor);

        Notification::assertSentToTimes($owner, MonitorCheckRecoveredNotification::class, 1);
        $this->assertSame(['monitor_check_down', 'monitor_check_recovered'], $this->bellTypes);
        $this->assertStringContainsString($check->name, (new MonitorCheckDownNotification($check->fresh()))->bellMessage('hu')['title']);
    }
}
