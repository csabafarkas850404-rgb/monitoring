<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Models\StatusPage;
use App\Domain\Monitoring\Services\StatusPageData;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicStatusPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00'));
    }

    /**
     * @param  list<Monitor>  $monitors
     */
    private function page(array $monitors = [], array $attributes = []): StatusPage
    {
        $page = StatusPage::factory()->create(['slug' => 'acme', 'title' => 'Acme status', ...$attributes]);
        foreach ($monitors as $index => $monitor) {
            $page->monitors()->attach($monitor, ['sort_order' => $index]);
        }

        return $page;
    }

    public function test_anyone_can_open_a_public_page_without_logging_in(): void
    {
        $monitor = Monitor::factory()->up()->create(['name' => 'Website']);
        $this->page([$monitor]);

        $this->withHeader('Accept-Language', 'en')->get('/status/acme')
            ->assertOk()
            ->assertSee('Acme status')
            ->assertSee('All systems operational')
            ->assertSee('Website')
            ->assertSee('Operational');
    }

    public function test_unknown_and_draft_pages_are_not_found_for_visitors_but_the_owner_can_preview(): void
    {
        $this->get('/status/nothing-here')->assertNotFound();

        $page = $this->page([], ['is_public' => false]);

        $this->get('/status/acme')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/status/acme')->assertNotFound();
        $this->actingAs($page->user)->withHeader('Accept-Language', 'en')->get('/status/acme')->assertOk()->assertSee('not public yet');
    }

    public function test_the_overall_state_comes_from_the_active_monitors(): void
    {
        $data = app(StatusPageData::class);
        $make = fn (array $monitors): string => $data->for($this->page($monitors, ['slug' => 'p'.StatusPage::count()]))['overall'];

        $this->assertSame('operational', $make([Monitor::factory()->up()->create(), Monitor::factory()->up()->create()]));
        $this->assertSame('degraded', $make([Monitor::factory()->up()->create(), Monitor::factory()->create(['status' => 'degraded'])]));
        $this->assertSame('outage', $make([Monitor::factory()->up()->create(), Monitor::factory()->down()->create()]));
        $this->assertSame('operational', $make([Monitor::factory()->up()->create(), Monitor::factory()->paused()->down()->create()]));
        $this->assertSame('unknown', $make([Monitor::factory()->paused()->up()->create()]));
        $this->assertSame('unknown', $make([Monitor::factory()->create()]));
        $this->assertSame('unknown', $make([]));
    }

    public function test_display_names_and_order_apply_and_deleted_monitors_disappear(): void
    {
        $first = Monitor::factory()->up()->create(['name' => 'Internal name']);
        $second = Monitor::factory()->up()->create(['name' => 'Second']);
        $gone = Monitor::factory()->up()->create(['name' => 'Deleted one']);
        $page = $this->page([$first, $second, $gone]);
        $page->monitors()->updateExistingPivot($first->id, ['display_name' => 'Public API', 'sort_order' => 5]);
        $gone->delete();

        $rows = app(StatusPageData::class)->for($page)['monitors'];

        $this->assertSame(['Second', 'Public API'], array_column($rows, 'name'));
    }

    public function test_it_builds_90_days_of_uptime_from_daily_stats_and_todays_results(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $page = $this->page([$monitor]);
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-12-06', 'checks' => 100, 'failures' => 10, 'uptime_percent' => 90]);
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-10-01', 'checks' => 100, 'failures' => 0, 'uptime_percent' => 100]);
        MonitorDailyStat::create(['monitor_id' => $monitor->id, 'date' => '2026-08-01', 'checks' => 100, 'failures' => 100, 'uptime_percent' => 0]);
        MonitorCheckResult::factory()->for($monitor)->count(9)->create(['checked_at' => '2026-12-07 08:00:00']);
        MonitorCheckResult::factory()->for($monitor)->failed()->create(['checked_at' => '2026-12-07 09:00:00']);

        $row = app(StatusPageData::class)->for($page)['monitors'][0];

        $this->assertCount(90, $row['days']);
        $this->assertSame('2026-12-07', $row['days'][89]['date']);
        $this->assertSame('2026-09-09', $row['days'][0]['date']);
        $this->assertSame(90.0, $row['days'][88]['uptime']);
        $this->assertSame(90.0, $row['days'][89]['uptime']);
        $this->assertNull($row['days'][87]['uptime']);
        $this->assertSame(100.0, collect($row['days'])->firstWhere('date', '2026-10-01')['uptime']);
        // 210 mérés, 11 hiba: az augusztusi nap kívül esik a 90 napon
        $this->assertSame(round((210 - 11) / 210 * 100, 2), $row['uptime']);
    }

    public function test_it_lists_recent_and_open_incidents_without_internal_details(): void
    {
        $monitor = Monitor::factory()->down()->create(['name' => 'Website', 'url' => 'https://internal-secret.example.com/health']);
        $page = $this->page([$monitor]);
        MonitorIncident::factory()->for($monitor)->create(['started_at' => now()->subMinutes(30), 'last_error' => 'unexpected_status: 503']);
        MonitorIncident::factory()->for($monitor)->resolved()->create(['started_at' => now()->subDays(3), 'resolved_at' => now()->subDays(3)->addMinutes(20), 'last_error' => 'timeout']);
        MonitorIncident::factory()->for($monitor)->resolved()->create(['started_at' => now()->subDays(40), 'resolved_at' => now()->subDays(40)->addHour()]);

        $html = $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertOk()->assertSee('Service outage')->assertSee('Ongoing')->assertSee('Resolved')->getContent();

        $this->assertCount(2, app(StatusPageData::class)->for($page)['incidents']);
        $this->assertStringNotContainsString('internal-secret', $html);
        $this->assertStringNotContainsString('503', $html);
        $this->assertStringNotContainsString('timeout', $html);
    }

    public function test_the_page_data_is_cached_briefly(): void
    {
        $monitor = Monitor::factory()->up()->create(['name' => 'Website']);
        $page = $this->page([$monitor]);

        $this->get('/status/acme')->assertOk();
        $monitor->forceFill(['status' => 'down'])->save();

        $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertSee('All systems operational');

        Cache::forget(StatusPageData::cacheKey($page));
        $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertSee('Service outage');
    }

    public function test_a_password_protected_page_shows_nothing_until_unlocked(): void
    {
        $monitor = Monitor::factory()->up()->create(['name' => 'Secret service']);
        $this->page([$monitor], ['password_hash' => 'correct-horse']);

        $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertOk()->assertSee('password protected')->assertDontSee('Secret service');

        $this->post('/status/acme/unlock', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->get('/status/acme')->assertDontSee('Secret service');

        $this->post('/status/acme/unlock', ['password' => 'correct-horse'])->assertRedirect(route('status-page.show', 'acme'));
        $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertOk()->assertSee('Secret service');
    }

    public function test_changing_the_password_locks_the_page_again_and_the_owner_needs_no_password(): void
    {
        $page = $this->page([], ['password_hash' => 'first-password']);

        $this->post('/status/acme/unlock', ['password' => 'first-password']);
        $this->get('/status/acme')->assertOk()->assertDontSee(__('monitoring.status_page.password_required'));

        $page->update(['password_hash' => 'second-password']);
        $this->get('/status/acme')->assertSee(__('monitoring.status_page.password_required'));

        $this->actingAs($page->user)->get('/status/acme')->assertDontSee(__('monitoring.status_page.password_required'));
    }

    public function test_unlocking_an_unprotected_or_draft_page_is_refused(): void
    {
        $this->page();
        $this->post('/status/acme/unlock', ['password' => 'anything'])->assertSessionHasErrors('password');

        StatusPage::query()->update(['is_public' => false, 'password_hash' => bcrypt('x')]);
        $this->post('/status/acme/unlock', ['password' => 'x'])->assertNotFound();
    }

    public function test_the_page_is_throttled_and_branded(): void
    {
        $this->page();

        $this->get('/status/acme')->assertSee(config('app.name'));
        foreach (range(1, 119) as $ignored) {
            $this->get('/status/acme');
        }
        $this->get('/status/acme')->assertStatus(429);
    }
}
