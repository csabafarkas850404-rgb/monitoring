<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorGroup;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorGroupTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Queue::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['name' => 'Webshop', 'type' => 'http', 'url' => 'https://example.com/', 'check_interval_seconds' => 60, ...$overrides];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $group = MonitorGroup::factory()->create();

        $this->get(route('groups.index'))->assertRedirect(route('login'));
        $this->delete(route('groups.destroy', $group))->assertRedirect(route('login'));
        $this->get(route('reports.show', '2026-11'))->assertRedirect(route('login'));
    }

    public function test_an_agency_plan_user_creates_a_group_through_the_monitor_form_and_reuses_it(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['group_name' => '  Acme Kft  ']))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['name' => 'Blog', 'group_name' => 'Acme Kft']))->assertSessionHasNoErrors();

        $this->assertSame(1, MonitorGroup::query()->count());
        $group = MonitorGroup::query()->firstOrFail();
        $this->assertSame('Acme Kft', $group->name);
        $this->assertSame($user->id, $group->user_id);
        $this->assertSame(2, $group->monitors()->count());
    }

    public function test_an_empty_group_name_clears_the_group_on_update(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create();
        $monitor = Monitor::factory()->for($user)->create(['check_interval_seconds' => 60]);
        $monitor->forceFill(['monitor_group_id' => $group->id])->save();

        $this->actingAs($user)->patch(route('monitors.update', $monitor), $this->payload(['group_name' => '']))->assertSessionHasNoErrors();

        $this->assertNull($monitor->fresh()->monitor_group_id);
    }

    public function test_a_group_cannot_be_set_without_an_agency_plan(): void
    {
        $user = $this->userOn(SubscriptionPlan::Standard);

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['group_name' => 'Acme']))->assertSessionHasErrors('group_name');

        $this->assertSame(0, MonitorGroup::query()->count());
        $this->assertSame(0, Monitor::query()->count());
    }

    public function test_the_group_field_is_disabled_with_an_upgrade_hint_on_lower_plans(): void
    {
        $this->actingAs($this->userOn(SubscriptionPlan::Standard))->get(route('monitors.create'))
            ->assertOk()->assertDontSee('name="group_name"', false)->assertSee(__('monitoring.groups.upgrade_required'));

        $this->actingAs($this->userOn(SubscriptionPlan::Platinum))->get(route('monitors.create'))
            ->assertOk()->assertSee('name="group_name"', false);
    }

    public function test_the_dashboard_filters_by_group_and_shows_the_badge(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $acme = MonitorGroup::factory()->for($user)->create(['name' => 'Acme']);
        $other = MonitorGroup::factory()->for($user)->create(['name' => 'Globex']);
        Monitor::factory()->for($user)->create(['name' => 'Acme shop'])->forceFill(['monitor_group_id' => $acme->id])->save();
        Monitor::factory()->for($user)->create(['name' => 'Globex shop'])->forceFill(['monitor_group_id' => $other->id])->save();
        Monitor::factory()->for($user)->create(['name' => 'Loose site']);

        $this->actingAs($user)->get(route('monitors.index', ['group' => $acme->id]))
            ->assertOk()->assertSee('Acme shop')->assertDontSee('Globex shop')->assertDontSee('Loose site');
        $this->actingAs($user)->get(route('monitors.index', ['group' => 'none']))
            ->assertOk()->assertSee('Loose site')->assertDontSee('Acme shop');
        $this->actingAs($user)->get(route('monitors.index'))
            ->assertOk()->assertSee('Acme shop')->assertSee('Globex shop')->assertSee('Loose site');
    }

    public function test_the_index_lists_groups_with_counts_and_delete_keeps_the_monitors(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create(['name' => 'Acme']);
        $monitor = Monitor::factory()->for($user)->create();
        $monitor->forceFill(['monitor_group_id' => $group->id])->save();
        MonitorGroup::factory()->create(['name' => 'Foreign group']);

        $this->actingAs($user)->get(route('groups.index'))->assertOk()->assertSee('Acme')->assertDontSee('Foreign group');

        $this->actingAs($user)->delete(route('groups.destroy', $group))->assertRedirect(route('groups.index'));

        $this->assertDatabaseMissing('monitor_groups', ['id' => $group->id]);
        $this->assertNull($monitor->fresh()->monitor_group_id);
    }

    public function test_a_foreign_group_cannot_be_deleted(): void
    {
        $group = MonitorGroup::factory()->create();

        $this->actingAs($this->userOn(SubscriptionPlan::Premium))->delete(route('groups.destroy', $group))->assertForbidden();

        $this->assertDatabaseHas('monitor_groups', ['id' => $group->id]);
    }

    public function test_the_same_group_name_for_two_users_does_not_collide(): void
    {
        $first = $this->userOn(SubscriptionPlan::Premium);
        $second = $this->userOn(SubscriptionPlan::Premium);

        $this->actingAs($first)->post(route('monitors.store'), $this->payload(['group_name' => 'Acme']));
        $this->actingAs($second)->post(route('monitors.store'), $this->payload(['group_name' => 'Acme']));

        $this->assertSame(2, MonitorGroup::query()->where('name', 'Acme')->count());
    }
}
