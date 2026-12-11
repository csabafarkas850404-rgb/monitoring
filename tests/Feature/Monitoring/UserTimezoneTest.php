<?php

namespace Tests\Feature\Monitoring;

use App\Models\Monitor;
use App\Models\MonitorIncident;
use App\Models\User;
use App\Notifications\MonitorDownNotification;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private function downMail(User $owner): string
    {
        $monitor = Monitor::factory()->unowned()->make(['name' => 'Webshop', 'url' => 'https://shop.example.com/']);
        $monitor->user_id = $owner->id;
        $monitor->setRelation('user', $owner);
        $incident = MonitorIncident::factory()->make(['monitor_id' => 0, 'started_at' => CarbonImmutable::parse('2026-12-07 10:00:00', 'UTC'), 'last_error' => 'unexpected_status: 503']);

        return (string) (new MonitorDownNotification($monitor, $incident))->toMail($owner)->render();
    }

    public function test_the_down_alert_uses_the_owners_profile_timezone(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $owner = User::factory()->create();
        $owner->profile->update(['timezone' => 'Asia/Tokyo']);

        $this->assertStringContainsString('2026-12-07 19:00 JST', $this->downMail($owner));
    }

    public function test_the_down_alert_falls_back_to_the_configured_timezone_without_a_profile(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $owner = User::factory()->withoutProfile()->create();

        $this->assertStringContainsString('2026-12-07 11:00 CET', $this->downMail($owner));
        $this->assertSame('Europe/Budapest', $owner->displayTimezone());
    }

    public function test_local_time_uses_the_given_timezone_or_the_configured_one(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $time = CarbonImmutable::parse('2026-12-07 10:00:00', 'UTC');

        $this->assertSame('19:00', LocalTime::of($time, 'Asia/Tokyo')->format('H:i'));
        $this->assertSame('11:00', LocalTime::of($time)->format('H:i'));
    }
}
