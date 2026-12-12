<?php

namespace Tests\Feature\Monitoring\Http;

use App\Contracts\HostResolver;
use App\Enums\MonitorStatus;
use App\Enums\SubscriptionPlan;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorCheckTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('hu');
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['name' => 'Adatbázis', 'path' => '/health/db', ...$overrides];
    }

    private function monitorFor(User $user): Monitor
    {
        return Monitor::factory()->for($user)->create(['url' => 'https://example.com/']);
    }

    public function test_a_check_is_created_with_a_generated_encrypted_token_and_defaults(): void
    {
        $user = $this->userOn(SubscriptionPlan::Standard);
        $monitor = $this->monitorFor($user);

        $response = $this->actingAs($user)->post(route('monitors.checks.store', $monitor), $this->payload());

        $check = $monitor->checks()->firstOrFail();
        $response->assertRedirect(route('monitors.checks.show', [$monitor, $check]));
        $this->assertSame('/health/db', $check->path);
        $this->assertSame([200, 299, 10], [$check->expected_status_min, $check->expected_status_max, $check->timeout_seconds]);
        $this->assertSame(MonitorStatus::Pending, $check->status);
        $this->assertSame(40, strlen($check->token));
        $this->assertNotSame($check->token, DB::table('monitor_checks')->where('id', $check->id)->value('token'));
    }

    public function test_invalid_paths_and_duplicate_names_are_rejected(): void
    {
        $user = $this->userOn(SubscriptionPlan::Standard);
        $monitor = $this->monitorFor($user);
        MonitorCheck::factory()->for($monitor)->create(['name' => 'Adatbázis']);

        foreach (['health/db', '//evil.example.org/x', '/has space', 'https://evil.example.org/', '/frag#ment'] as $path) {
            $this->actingAs($user)->post(route('monitors.checks.store', $monitor), $this->payload(['name' => 'Más', 'path' => $path]))->assertSessionHasErrors('path');
        }

        $this->actingAs($user)->post(route('monitors.checks.store', $monitor), $this->payload(['path' => '/health/other']))->assertSessionHasErrors('name');
        $this->assertSame(1, $monitor->checks()->count());
    }

    public function test_the_plan_limit_per_monitor_is_enforced(): void
    {
        $user = $this->userOn(SubscriptionPlan::Free);
        $monitor = $this->monitorFor($user);
        MonitorCheck::factory()->for($monitor)->create();

        $this->actingAs($user)->post(route('monitors.checks.store', $monitor), $this->payload())
            ->assertRedirect(route('monitors.show', $monitor))
            ->assertSessionHas('error');

        $this->assertSame(1, $monitor->checks()->count());
    }

    public function test_a_tcp_monitor_cannot_have_custom_checks(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->tcpPort()->for($user)->create();

        $this->actingAs($user)->post(route('monitors.checks.store', $monitor), $this->payload())->assertSessionHas('error');

        $this->assertSame(0, MonitorCheck::query()->count());
    }

    public function test_other_users_cannot_touch_the_checks_of_a_monitor(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $monitor = $this->monitorFor($owner);
        $check = MonitorCheck::factory()->for($monitor)->create();

        $this->actingAs($stranger)->post(route('monitors.checks.store', $monitor), $this->payload(['name' => 'X']))->assertForbidden();
        $this->actingAs($stranger)->get(route('monitors.checks.show', [$monitor, $check]))->assertForbidden();
        $this->actingAs($stranger)->patch(route('monitors.checks.update', [$monitor, $check]), $this->payload())->assertForbidden();
        $this->actingAs($stranger)->delete(route('monitors.checks.destroy', [$monitor, $check]))->assertForbidden();
        $this->actingAs($stranger)->post(route('monitors.checks.token', [$monitor, $check]))->assertForbidden();
        $this->actingAs($stranger)->post(route('monitors.checks.run', [$monitor, $check]))->assertForbidden();
        $this->assertModelExists($check);
    }

    public function test_a_check_of_another_monitor_is_not_found_under_this_monitor(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitorFor($user);
        $other = $this->monitorFor($user);
        $foreignCheck = MonitorCheck::factory()->for($other)->create();

        $this->actingAs($user)->get(route('monitors.checks.show', [$monitor, $foreignCheck]))->assertNotFound();
        $this->actingAs($user)->delete(route('monitors.checks.destroy', [$monitor, $foreignCheck]))->assertNotFound();
        $this->assertModelExists($foreignCheck);
    }

    public function test_the_detail_page_shows_the_url_the_token_and_the_examples(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitorFor($user);
        $check = MonitorCheck::factory()->for($monitor)->create(['name' => 'Redis', 'path' => '/health/redis']);

        $this->actingAs($user)->get(route('monitors.checks.show', [$monitor, $check]))
            ->assertOk()
            ->assertSee('https://example.com/health/redis')
            ->assertSee($check->token)
            ->assertSee('X-Monitoring-Token')
            ->assertSee('Route::get', false)
            ->assertSee('health-db.php')
            ->assertSee('express', false);
    }

    public function test_the_monitor_page_lists_the_checks_with_their_state(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitorFor($user);
        MonitorCheck::factory()->for($monitor)->down()->create(['name' => 'Sorfeldolgozó']);

        $this->actingAs($user)->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('Sorfeldolgozó')
            ->assertSee(__('monitoring.status.down'));
    }

    public function test_saving_resets_the_previous_result(): void
    {
        $user = $this->userOn(SubscriptionPlan::Standard);
        $monitor = $this->monitorFor($user);
        $check = MonitorCheck::factory()->for($monitor)->down()->create();

        $this->actingAs($user)->patch(route('monitors.checks.update', [$monitor, $check]), $this->payload(['name' => 'Új név', 'path' => '/ping', 'keyword' => 'ok', 'expected_status_min' => 200, 'expected_status_max' => 204, 'timeout_seconds' => 5]))
            ->assertRedirect(route('monitors.checks.show', [$monitor, $check]));

        $check->refresh();
        $this->assertSame(['Új név', '/ping', 'ok', 204, 5], [$check->name, $check->path, $check->keyword, $check->expected_status_max, $check->timeout_seconds]);
        $this->assertSame(MonitorStatus::Pending, $check->status);
        $this->assertNull($check->last_error);
        $this->assertSame(0, $check->consecutive_failures);
    }

    public function test_deleting_a_check_and_regenerating_its_token(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitorFor($user);
        $check = MonitorCheck::factory()->for($monitor)->create();
        $oldToken = $check->token;

        $this->actingAs($user)->post(route('monitors.checks.token', [$monitor, $check]))->assertSessionHas('success');
        $this->assertNotSame($oldToken, $check->fresh()->token);

        $this->actingAs($user)->delete(route('monitors.checks.destroy', [$monitor, $check]))->assertRedirect(route('monitors.show', $monitor));
        $this->assertModelMissing($check);
    }

    public function test_the_test_run_reports_the_result_and_updates_the_state(): void
    {
        $user = User::factory()->create();
        $monitor = $this->monitorFor($user);
        $check = MonitorCheck::factory()->for($monitor)->create(['path' => '/health/db']);

        $status = 200;
        Http::fake(['example.com/*' => function () use (&$status) {
            return Http::response('', $status);
        }]);
        $this->actingAs($user)->post(route('monitors.checks.run', [$monitor, $check]))->assertSessionHas('success');
        $this->assertSame(MonitorStatus::Up, $check->fresh()->status);

        $status = 503;
        $this->actingAs($user)->post(route('monitors.checks.run', [$monitor, $check]))->assertSessionHas('error');
        $this->assertSame(MonitorStatus::Degraded, $check->fresh()->status);
    }
}
