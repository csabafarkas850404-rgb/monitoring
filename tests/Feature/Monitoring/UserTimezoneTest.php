<?php

namespace Tests\Feature\Monitoring;

use App\Models\Monitor;
use App\Models\MonitorIncident;
use App\Models\StatusPage;
use App\Models\User;
use App\Notifications\DomainExpiringSoonNotification;
use App\Notifications\MonitorDownNotification;
use App\Notifications\SslExpiringSoonNotification;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    public function test_the_ssl_and_domain_expiry_alerts_show_the_date_in_the_owners_timezone(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $owner = User::factory()->create();
        $owner->profile->update(['timezone' => 'Asia/Tokyo']);
        $monitor = Monitor::factory()->for($owner)->create([
            'ssl_expires_at' => CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'),
            'domain_expires_at' => CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'),
        ]);

        // UTC szerint még 2026-12-31, Tokióban már 2027-01-01.
        $this->assertStringContainsString('2027-01-01', (string) (new SslExpiringSoonNotification($monitor, 10))->toMail($owner)->render());
        $this->assertStringContainsString('2027-01-01', (string) (new DomainExpiringSoonNotification($monitor, 10))->toMail($owner)->render());
    }

    public function test_the_monitor_detail_page_shows_incident_times_in_the_viewers_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'UTC'));
        $user = User::factory()->create();
        $user->profile->update(['timezone' => 'Asia/Tokyo']);
        $monitor = Monitor::factory()->for($user)->down()->create();
        MonitorIncident::factory()->for($monitor)->create(['started_at' => CarbonImmutable::parse('2026-12-07 10:00:00', 'UTC')]);

        $this->actingAs($user)->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('2026-12-07 19:00');
    }

    public function test_the_public_status_page_uses_the_page_owners_timezone(): void
    {
        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'UTC'));
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $owner = User::factory()->create();
        $owner->profile->update(['timezone' => 'Asia/Tokyo']);
        $monitor = Monitor::factory()->for($owner)->down()->create(['name' => 'Website']);
        $page = StatusPage::factory()->create(['user_id' => $owner->id, 'slug' => 'tz-page', 'is_public' => true]);
        $page->monitors()->attach($monitor, ['sort_order' => 0]);
        MonitorIncident::factory()->for($monitor)->create(['started_at' => CarbonImmutable::parse('2026-12-07 10:00:00', 'UTC')]);

        // A látogató bejelentkezés nélkül is a tulajdonos időzónáját látja (Tokió: UTC+9, nem Budapest).
        $this->get('/status/tz-page')
            ->assertOk()
            ->assertSee('2026-12-07 19:00')
            ->assertSee('2026-12-07 21:00')
            ->assertDontSee('2026-12-07 11:00');
    }
}
