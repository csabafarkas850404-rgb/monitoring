<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorChannelAssignmentTest extends TestCase
{
    use RefreshDatabase;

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
        return ['name' => 'Shop', 'type' => 'http', 'url' => 'https://example.com/', 'check_interval_seconds' => 300, ...$overrides];
    }

    public function test_the_form_offers_only_the_users_own_channels_and_disables_unverified_ones(): void
    {
        $user = User::factory()->create();
        $verified = AlertChannel::factory()->for($user)->create(['name' => 'Ops', 'config' => ['address' => 'ops@example.com']]);
        $pending = AlertChannel::factory()->for($user)->unverified()->create(['name' => 'Pending one']);
        AlertChannel::factory()->create(['name' => 'Foreign channel']);

        $this->actingAs($user)->get(route('monitors.create'))
            ->assertOk()
            ->assertSee('id="alert-channel-'.$verified->id.'"', false)
            ->assertSee('Pending one')
            ->assertDontSee('Foreign channel');

        $html = $this->actingAs($user)->get(route('monitors.create'))->getContent();
        $this->assertMatchesRegularExpression('/id="alert-channel-'.$pending->id.'"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="alert-channel-'.$verified->id.'"[^>]*disabled/', $html);
    }

    public function test_a_monitor_is_created_with_the_selected_channels(): void
    {
        $user = User::factory()->create();
        $first = AlertChannel::factory()->for($user)->create();
        $second = AlertChannel::factory()->for($user)->create();
        AlertChannel::factory()->for($user)->create();

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['alert_channel_ids' => [$first->id, $second->id, $first->id]]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], Monitor::sole()->alertChannels->pluck('id')->all());
    }

    public function test_another_users_channel_cannot_be_assigned(): void
    {
        $user = User::factory()->create();
        $foreign = AlertChannel::factory()->create();

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['alert_channel_ids' => [$foreign->id]]))
            ->assertSessionHasErrors('alert_channel_ids.0');

        $this->assertDatabaseCount('monitors', 0);
    }

    public function test_updating_replaces_the_assignment_and_the_edit_form_shows_it(): void
    {
        $user = User::factory()->create();
        $first = AlertChannel::factory()->for($user)->create();
        $second = AlertChannel::factory()->for($user)->create();
        $monitor = Monitor::factory()->for($user)->create(['url' => 'https://example.com/']);
        $monitor->alertChannels()->attach($first);

        $html = $this->actingAs($user)->get(route('monitors.edit', $monitor))->getContent();
        $this->assertMatchesRegularExpression('/id="alert-channel-'.$first->id.'"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="alert-channel-'.$second->id.'"[^>]*checked/', $html);

        $this->actingAs($user)->patch(route('monitors.update', $monitor), $this->payload(['alert_channel_ids' => [$second->id]]))->assertSessionHasNoErrors();
        $this->assertSame([$second->id], $monitor->fresh()->alertChannels->pluck('id')->all());

        $this->actingAs($user)->patch(route('monitors.update', $monitor), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame([], $monitor->fresh()->alertChannels->pluck('id')->all());
    }

    public function test_the_detail_page_lists_the_assigned_channels(): void
    {
        $user = User::factory()->create();
        $channel = AlertChannel::factory()->for($user)->create(['name' => 'Night shift', 'config' => ['address' => 'night@example.com']]);
        $monitor = Monitor::factory()->for($user)->create();
        $monitor->alertChannels()->attach($channel);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.show', $monitor))
            ->assertOk()
            ->assertSee('Your account email (always)')
            ->assertSee('Night shift')
            ->assertSee('night@example.com');
    }
}
