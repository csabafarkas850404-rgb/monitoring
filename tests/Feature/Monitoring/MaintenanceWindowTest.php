<?php

namespace Tests\Feature\Monitoring;

use App\Contracts\HostResolver;
use App\Enums\MonitorStatus;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorCheckResult;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\MaintenanceWindows;
use App\Services\MonitorCheckRunner;
use App\Services\StatusPageData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MaintenanceWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00'));
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => Http::response('', 503)]);
    }

    private function monitor(?User $user = null): Monitor
    {
        return Monitor::factory()->for($user ?? User::factory()->create())->create(['url' => 'http://example.com/']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['starts_at' => '2026-12-12T14:00', 'ends_at' => '2026-12-12T16:00', ...$overrides];
    }

    public function test_a_monitor_under_maintenance_is_not_checked(): void
    {
        $monitor = $this->monitor();
        MaintenanceWindow::factory()->forMonitor($monitor)->create();

        app(MonitorCheckRunner::class)->run($monitor);

        $this->assertSame(0, MonitorCheckResult::count());
        $this->assertSame(MonitorStatus::Pending, $monitor->fresh()->status);
        $this->assertSame('maintenance', $monitor->displayStatus());
        Http::assertNothingSent();
    }

    public function test_the_check_runs_again_once_the_window_has_ended(): void
    {
        $monitor = $this->monitor();
        MaintenanceWindow::factory()->forMonitor($monitor)->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addMinutes(30)]);

        $this->travel(31)->minutes();
        app(MonitorCheckRunner::class)->run($monitor);

        $this->assertSame(1, MonitorCheckResult::count());
        $this->assertSame('degraded', $monitor->fresh()->displayStatus());
    }

    public function test_an_upcoming_or_past_window_does_not_pause_checks(): void
    {
        $monitor = $this->monitor();
        MaintenanceWindow::factory()->forMonitor($monitor)->upcoming()->create();
        MaintenanceWindow::factory()->forMonitor($monitor)->past()->create();

        app(MonitorCheckRunner::class)->run($monitor);

        $this->assertSame(1, MonitorCheckResult::count());
    }

    public function test_a_window_for_one_monitor_does_not_affect_another_and_an_all_monitors_window_does(): void
    {
        $user = User::factory()->create();
        $first = $this->monitor($user);
        $second = $this->monitor($user);
        MaintenanceWindow::factory()->forMonitor($first)->create();

        $this->assertTrue($first->isUnderMaintenance());
        $this->assertFalse($second->isUnderMaintenance());

        MaintenanceWindow::factory()->create(['user_id' => $user->id, 'monitor_id' => null]);
        MaintenanceWindows::forget($user->id);

        $this->assertTrue($second->isUnderMaintenance());
        $this->assertFalse($this->monitor()->isUnderMaintenance());
    }

    public function test_the_status_page_shows_maintenance_when_every_service_is_under_it(): void
    {
        $monitor = Monitor::factory()->up()->create();
        MaintenanceWindow::factory()->forMonitor($monitor)->create();
        $page = StatusPage::factory()->create(['slug' => 'acme']);
        $page->monitors()->attach($monitor);

        $data = app(StatusPageData::class)->for($page);

        $this->assertSame('maintenance', $data['overall']);
        $this->assertSame('maintenance', $data['monitors'][0]['status']);
        $this->withHeader('Accept-Language', 'en')->get('/status/acme')->assertOk()->assertSee('Scheduled maintenance in progress');
    }

    public function test_the_status_page_stays_operational_when_only_some_services_are_under_maintenance(): void
    {
        $user = User::factory()->create();
        $up = Monitor::factory()->up()->for($user)->create();
        $maintained = Monitor::factory()->up()->for($user)->create();
        MaintenanceWindow::factory()->forMonitor($maintained)->create();
        $page = StatusPage::factory()->create();
        $page->monitors()->attach([$up->id, $maintained->id]);

        $this->assertSame('operational', app(StatusPageData::class)->for($page)['overall']);
    }

    public function test_guests_cannot_reach_the_maintenance_pages(): void
    {
        $this->get(route('maintenance.index'))->assertRedirect(route('login'));
        $this->post(route('maintenance.store'), $this->payload())->assertRedirect(route('login'));
    }

    public function test_a_user_can_create_a_window_entered_in_their_own_time_zone(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitor($user);

        $this->actingAs($user)->post(route('maintenance.store'), $this->payload(['monitor_id' => $monitor->id, 'title' => 'DB upgrade']))
            ->assertRedirect(route('maintenance.index'));

        $window = MaintenanceWindow::firstOrFail();
        $this->assertSame($user->id, $window->user_id);
        $this->assertSame($monitor->id, $window->monitor_id);
        $this->assertSame('DB upgrade', $window->title);
        // A felhasználó (alapértelmezett) időzónája Europe/Budapest (tél: UTC+1), az adatbázisba UTC kerül.
        $this->assertSame('2026-12-12 13:00:00', $window->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 15:00:00', $window->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_creating_a_window_takes_effect_immediately_despite_the_cache(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitor($user);
        $this->assertFalse($monitor->isUnderMaintenance());

        $this->actingAs($user)->post(route('maintenance.store'), $this->payload(['starts_at' => '2026-12-12T12:00', 'ends_at' => '2026-12-12T15:00']))->assertRedirect();

        $this->assertTrue($monitor->isUnderMaintenance());

        $this->actingAs($user)->delete(route('maintenance.destroy', MaintenanceWindow::firstOrFail()))->assertRedirect();

        $this->assertFalse($monitor->isUnderMaintenance());
    }

    public function test_invalid_windows_are_rejected(): void
    {
        $user = User::factory()->create();
        $foreignMonitor = $this->monitor();

        $this->actingAs($user);

        $this->post(route('maintenance.store'), $this->payload(['ends_at' => '2026-12-12T14:00']))->assertSessionHasErrors('ends_at');
        $this->post(route('maintenance.store'), $this->payload(['starts_at' => '2026-12-12T08:00', 'ends_at' => '2026-12-12T09:00']))->assertSessionHasErrors('ends_at');
        $this->post(route('maintenance.store'), $this->payload(['ends_at' => '2027-02-12T16:00']))->assertSessionHasErrors('ends_at');
        $this->post(route('maintenance.store'), $this->payload(['monitor_id' => $foreignMonitor->id]))->assertSessionHasErrors('monitor_id');
        $this->post(route('maintenance.store'), $this->payload(['starts_at' => 'tomorrow']))->assertSessionHasErrors('starts_at');

        $this->assertSame(0, MaintenanceWindow::count());
    }

    public function test_the_open_window_limit_is_enforced(): void
    {
        $user = User::factory()->create();
        MaintenanceWindow::factory()->count(50)->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('maintenance.store'), $this->payload())->assertSessionHasErrors('starts_at');
    }

    public function test_the_index_lists_only_the_users_own_windows(): void
    {
        $user = User::factory()->create();
        MaintenanceWindow::factory()->create(['user_id' => $user->id, 'title' => 'Mine']);
        MaintenanceWindow::factory()->create(['title' => 'Someone elses']);

        $this->actingAs($user)->get(route('maintenance.index'))->assertOk()->assertSee('Mine')->assertDontSee('Someone elses');
    }

    public function test_only_the_owner_can_delete_a_window(): void
    {
        $owner = User::factory()->create();
        $window = MaintenanceWindow::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->create())->delete(route('maintenance.destroy', $window))->assertNotFound();
        $this->assertModelExists($window);

        $this->actingAs($owner)->delete(route('maintenance.destroy', $window))->assertRedirect(route('maintenance.index'));
        $this->assertModelMissing($window);
    }

    public function test_the_monitor_page_tells_when_it_is_under_maintenance(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitor($user);
        MaintenanceWindow::factory()->forMonitor($monitor)->create();

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('scheduled maintenance');
    }
}
