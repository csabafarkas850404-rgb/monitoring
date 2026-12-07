<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Events\DomainExpiringSoon;
use App\Domain\Monitoring\Events\SslExpiringSoon;
use App\Domain\Monitoring\Jobs\SendChannelAlertJob;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Notifications\DomainExpiringSoonNotification;
use App\Domain\Monitoring\Notifications\MonitorDownNotification;
use App\Domain\Monitoring\Notifications\MonitorRecoveredNotification;
use App\Domain\Monitoring\Notifications\SslExpiringSoonNotification;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Enums\SubscriptionPlan;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorAlertsTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private int $responseStatus = 200;

    /** @var list<string> */
    private array $bellTypes = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Notification::fake();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => fn () => Http::response('', $this->responseStatus)]);

        $this->mock(UserNotificationService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendToUser')->andReturnUsing(function (User $user, string $type): DynamoUserNotification {
                $this->bellTypes[] = $type;

                return new DynamoUserNotification;
            });
        });
    }

    private function runCheck(Monitor $monitor): void
    {
        app(MonitorCheckRunner::class)->run($monitor->fresh());
    }

    public function test_going_down_sends_one_email_and_one_bell_notification_to_the_owner(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create(['url' => 'http://example.com/']);
        $this->responseStatus = 503;

        $this->runCheck($monitor);
        Notification::assertNothingSent();

        $this->runCheck($monitor);
        $this->runCheck($monitor);

        Notification::assertSentToTimes($user, MonitorDownNotification::class, 1);
        $this->assertSame(['monitor_down'], $this->bellTypes);
    }

    public function test_recovery_sends_a_recovery_notification_once(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create(['url' => 'http://example.com/']);
        $this->responseStatus = 503;
        $this->runCheck($monitor);
        $this->runCheck($monitor);

        $this->responseStatus = 200;
        $this->runCheck($monitor);
        $this->runCheck($monitor);

        Notification::assertSentToTimes($user, MonitorRecoveredNotification::class, 1);
        $this->assertSame(['monitor_down', 'monitor_recovered'], $this->bellTypes);
    }

    public function test_a_flapping_monitor_that_never_reaches_the_threshold_sends_nothing(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create(['url' => 'http://example.com/']);

        foreach ([503, 200, 503, 200] as $status) {
            $this->responseStatus = $status;
            $this->runCheck($monitor);
        }

        Notification::assertNothingSent();
        $this->assertSame([], $this->bellTypes);
    }

    public function test_expiry_events_send_the_matching_notifications(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();

        SslExpiringSoon::dispatch($monitor, 13, 14);
        DomainExpiringSoon::dispatch($monitor, 6, 7);

        Notification::assertSentToTimes($user, SslExpiringSoonNotification::class, 1);
        Notification::assertSentToTimes($user, DomainExpiringSoonNotification::class, 1);
        $this->assertSame(['monitor_ssl_expiring', 'monitor_domain_expiring'], $this->bellTypes);
    }

    public function test_only_the_owner_is_notified(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $monitor = Monitor::factory()->for($owner)->create(['url' => 'http://example.com/']);
        $this->responseStatus = 503;

        $this->runCheck($monitor);
        $this->runCheck($monitor);

        Notification::assertSentTo($owner, MonitorDownNotification::class);
        Notification::assertNotSentTo($other, MonitorDownNotification::class);
    }

    public function test_assigned_verified_email_channels_also_receive_the_alert(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium, ['email' => 'owner@example.com']);
        $monitor = Monitor::factory()->for($user)->create(['url' => 'http://example.com/']);
        $monitor->alertChannels()->attach([
            AlertChannel::factory()->for($user)->create(['config' => ['address' => 'ops@example.com']])->id,
            AlertChannel::factory()->for($user)->unverified()->create(['config' => ['address' => 'pending@example.com']])->id,
            AlertChannel::factory()->for($user)->create(['config' => ['address' => 'Owner@Example.com']])->id,
            AlertChannel::factory()->for($user)->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/x']])->id,
        ]);
        AlertChannel::factory()->for($user)->create(['config' => ['address' => 'unassigned@example.com']]);
        Bus::fake([SendChannelAlertJob::class]);
        $this->responseStatus = 503;

        $this->runCheck($monitor);
        $this->runCheck($monitor);

        Notification::assertSentToTimes($user, MonitorDownNotification::class, 1);
        Notification::assertSentOnDemandTimes(MonitorDownNotification::class, 1);
        Notification::assertSentOnDemand(MonitorDownNotification::class, fn ($n, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ops@example.com');
        Bus::assertDispatchedTimes(SendChannelAlertJob::class, 1);
    }

    public function test_extra_recipients_get_a_generic_greeting_in_the_owners_language(): void
    {
        app()->setLocale('en');
        $monitor = Monitor::factory()->unowned()->make(['name' => 'Webshop', 'url' => 'https://shop.example.com/']);
        $incident = MonitorIncident::factory()->make(['monitor_id' => 0, 'last_error' => 'timeout']);

        $html = (string) (new MonitorDownNotification($monitor, $incident))->toMail(new AnonymousNotifiable)->render();

        $this->assertStringContainsString('Hi!', $html);
        $this->assertStringNotContainsString('monitoring.alerts', $html);
    }
}
