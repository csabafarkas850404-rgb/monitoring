<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Events\DomainExpiringSoon;
use App\Domain\Monitoring\Events\SslExpiringSoon;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorExpiryTracker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class MonitorExpiryTrackerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([SslExpiringSoon::class, DomainExpiringSoon::class]);
    }

    private function outcome(int $daysLeft): CheckOutcome
    {
        return CheckOutcome::passed(null, null, ['expires_at' => CarbonImmutable::now()->addDays($daysLeft)->addHour()->toIso8601String()]);
    }

    public function test_each_threshold_notifies_exactly_once(): void
    {
        $monitor = Monitor::factory()->create();
        $tracker = app(MonitorExpiryTracker::class);

        foreach ([40, 29, 28, 20, 13, 12, 6, 5, 1, 0] as $daysLeft) {
            $tracker->recordSsl($monitor->fresh(), $this->outcome($daysLeft));
        }

        $thresholds = [];
        Event::assertDispatched(SslExpiringSoon::class, function (SslExpiringSoon $event) use (&$thresholds): bool {
            $thresholds[] = $event->threshold;

            return true;
        });
        $this->assertSame([30, 14, 7, 1], $thresholds);
    }

    public function test_a_first_observation_close_to_expiry_sends_one_notification_not_a_series(): void
    {
        $monitor = Monitor::factory()->create();

        app(MonitorExpiryTracker::class)->recordSsl($monitor, $this->outcome(6));
        app(MonitorExpiryTracker::class)->recordSsl($monitor->fresh(), $this->outcome(5));

        Event::assertDispatchedTimes(SslExpiringSoon::class, 1);
        Event::assertDispatched(SslExpiringSoon::class, fn (SslExpiringSoon $event): bool => $event->threshold === 7 && $event->daysLeft === 6);
    }

    public function test_a_renewal_restarts_the_notifications(): void
    {
        $monitor = Monitor::factory()->create();
        $tracker = app(MonitorExpiryTracker::class);

        $tracker->recordSsl($monitor, $this->outcome(29));
        $tracker->recordSsl($monitor->fresh(), $this->outcome(90));
        $tracker->recordSsl($monitor->fresh(), $this->outcome(29));

        Event::assertDispatchedTimes(SslExpiringSoon::class, 2);
    }

    public function test_the_expiry_date_is_stored_and_domain_tracking_is_independent(): void
    {
        $monitor = Monitor::factory()->create();
        $tracker = app(MonitorExpiryTracker::class);

        $tracker->recordSsl($monitor, $this->outcome(20));
        $tracker->recordDomain($monitor->fresh(), $this->outcome(20));

        $monitor->refresh();
        $this->assertNotNull($monitor->ssl_expires_at);
        $this->assertNotNull($monitor->domain_expires_at);
        Event::assertDispatchedTimes(SslExpiringSoon::class, 1);
        Event::assertDispatchedTimes(DomainExpiringSoon::class, 1);
    }

    public function test_an_outcome_without_an_expiry_date_changes_nothing(): void
    {
        $monitor = Monitor::factory()->create();

        app(MonitorExpiryTracker::class)->recordDomain($monitor, CheckOutcome::passed(null, null, ['available' => false]));

        $this->assertNull($monitor->fresh()->domain_expires_at);
        Event::assertNotDispatched(DomainExpiringSoon::class);
    }
}
