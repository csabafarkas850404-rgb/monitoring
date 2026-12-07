<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class MonitorCrudTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'example.com' => ['93.184.216.34'],
            'db.example.com' => ['93.184.216.35'],
            'internal.example.com' => ['10.0.0.5'],
        ]));
        Queue::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Webshop',
            'type' => 'http',
            'url' => 'https://example.com/health',
            'check_interval_seconds' => 300,
            ...$overrides,
        ];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $monitor = Monitor::factory()->create();

        $this->get(route('monitors.index'))->assertRedirect(route('login'));
        $this->get(route('monitors.create'))->assertRedirect(route('login'));
        $this->post(route('monitors.store'), $this->payload())->assertRedirect(route('login'));
        $this->get(route('monitors.show', $monitor))->assertRedirect(route('login'));
        $this->delete(route('monitors.destroy', $monitor))->assertRedirect(route('login'));
    }

    public function test_the_create_form_renders_with_all_types(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('monitors.create'))
            ->assertOk()
            ->assertSee('name="type"', false)
            ->assertSee('value="tcp_port"', false)
            ->assertSee('data-for-types="keyword"', false);
    }

    public function test_it_creates_an_http_monitor_for_the_user_and_starts_the_first_check(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('monitors.store'), $this->payload());

        $monitor = Monitor::sole();
        $response->assertRedirect(route('monitors.show', $monitor))->assertSessionHas('success');
        $this->assertSame($user->id, $monitor->user_id);
        $this->assertSame(MonitorType::Http, $monitor->type);
        $this->assertSame(MonitorStatus::Pending, $monitor->status);
        $this->assertSame('GET', $monitor->method);
        $this->assertSame(10, $monitor->timeout_seconds);
        $this->assertSame([200, 399], [$monitor->expected_status_min, $monitor->expected_status_max]);
        $this->assertNull($monitor->host);
        $this->assertGreaterThan(now()->addSeconds(290)->timestamp, $monitor->next_check_at->timestamp);
        Queue::assertPushedOn('checks', RunMonitorCheckJob::class, fn (RunMonitorCheckJob $job): bool => $job->monitorId === $monitor->id);
    }

    public function test_it_creates_keyword_and_tcp_monitors_and_drops_fields_of_other_types(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['type' => 'keyword', 'keyword' => 'Welcome', 'host' => 'ignored.example.com', 'port' => 25]))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('monitors.store'), [
            'name' => 'Database', 'type' => 'tcp_port', 'host' => 'DB.example.com', 'port' => 5432, 'check_interval_seconds' => 60,
            'url' => 'https://ignored.example.com', 'keyword' => 'ignored',
        ])->assertSessionHasNoErrors();

        $keyword = Monitor::where('name', 'Webshop')->sole();
        $this->assertSame('Welcome', $keyword->keyword);
        $this->assertNull($keyword->host);
        $this->assertNull($keyword->port);

        $tcp = Monitor::where('name', 'Database')->sole();
        $this->assertSame('db.example.com', $tcp->host);
        $this->assertSame(5432, $tcp->port);
        $this->assertNull($tcp->url);
        $this->assertNull($tcp->keyword);
        $this->assertSame(60, $tcp->check_interval_seconds);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'unknown type' => [['type' => 'ping'], 'type'],
            'missing url' => [['url' => ''], 'url'],
            'internal address' => [['url' => 'http://127.0.0.1/'], 'url'],
            'metadata address' => [['url' => 'http://169.254.169.254/latest/'], 'url'],
            'host resolving to a private address' => [['url' => 'https://internal.example.com/'], 'url'],
            'ftp scheme' => [['url' => 'ftp://example.com/'], 'url'],
            'forbidden port' => [['url' => 'http://example.com:22/'], 'url'],
            'keyword type without keyword' => [['type' => 'keyword'], 'keyword'],
            'tcp type without host' => [['type' => 'tcp_port', 'port' => 22], 'host'],
            'tcp type without port' => [['type' => 'tcp_port', 'host' => 'db.example.com'], 'port'],
            'tcp host that is private' => [['type' => 'tcp_port', 'host' => 'internal.example.com', 'port' => 22], 'host'],
            'tcp host that is a url' => [['type' => 'tcp_port', 'host' => 'https://db.example.com', 'port' => 22], 'host'],
            'port out of range' => [['type' => 'tcp_port', 'host' => 'db.example.com', 'port' => 70000], 'port'],
            'interval not offered' => [['check_interval_seconds' => 5], 'check_interval_seconds'],
            'timeout too long' => [['timeout_seconds' => 120], 'timeout_seconds'],
            'status range reversed' => [['expected_status_min' => 400, 'expected_status_max' => 200], 'expected_status_max'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_it_rejects_invalid_input(array $overrides, string $field): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('monitors.store'), $this->payload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('monitors', 0);
        Queue::assertNotPushed(RunMonitorCheckJob::class);
    }

    public function test_the_owner_can_edit_and_update_a_monitor(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $monitor = Monitor::factory()->for($user)->create(['name' => 'Old', 'url' => 'https://example.com/']);

        $this->actingAs($user)->get(route('monitors.edit', $monitor))->assertOk()->assertSee('value="Old"', false);

        $this->actingAs($user)->patch(route('monitors.update', $monitor), $this->payload(['name' => 'New', 'check_interval_seconds' => 60, 'timeout_seconds' => 5, 'method' => 'HEAD']))
            ->assertRedirect(route('monitors.show', $monitor));

        $monitor->refresh();
        $this->assertSame('New', $monitor->name);
        $this->assertSame(60, $monitor->check_interval_seconds);
        $this->assertSame(5, $monitor->timeout_seconds);
        $this->assertSame('HEAD', $monitor->method);
        $this->assertSame($user->id, $monitor->user_id);
    }

    public function test_system_managed_fields_cannot_be_set_through_the_form(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->post(route('monitors.store'), $this->payload(['user_id' => $other->id, 'status' => 'up', 'health_score' => 100, 'is_paused' => true]))
            ->assertSessionHasNoErrors();

        $monitor = Monitor::sole();
        $this->assertSame($user->id, $monitor->user_id);
        $this->assertSame(MonitorStatus::Pending, $monitor->status);
        $this->assertNull($monitor->health_score);
        $this->assertFalse($monitor->is_paused);
    }

    public function test_it_pauses_resumes_and_deletes(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();

        $this->actingAs($user)->post(route('monitors.pause', $monitor))->assertRedirect()->assertSessionHas('success');
        $this->assertTrue($monitor->fresh()->is_paused);

        $this->actingAs($user)->post(route('monitors.resume', $monitor))->assertRedirect();
        $this->assertFalse($monitor->fresh()->is_paused);
        $this->assertLessThanOrEqual(now()->timestamp, $monitor->fresh()->next_check_at->timestamp);

        $this->actingAs($user)->delete(route('monitors.destroy', $monitor))->assertRedirect(route('monitors.index'));
        $this->assertSoftDeleted($monitor);
        $this->actingAs($user)->get(route('monitors.show', $monitor))->assertNotFound();
    }

    public function test_another_users_monitor_is_forbidden_on_every_action(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $monitor = Monitor::factory()->for($owner)->create(['name' => 'Private']);

        $this->actingAs($stranger);
        $this->get(route('monitors.show', $monitor))->assertForbidden();
        $this->get(route('monitors.edit', $monitor))->assertForbidden();
        $this->patch(route('monitors.update', $monitor), $this->payload())->assertForbidden();
        $this->delete(route('monitors.destroy', $monitor))->assertForbidden();
        $this->post(route('monitors.pause', $monitor))->assertForbidden();
        $this->post(route('monitors.resume', $monitor))->assertForbidden();

        $this->assertNotSoftDeleted($monitor);
        $this->assertSame('Private', $monitor->fresh()->name);
    }

    public function test_the_navigation_links_to_the_monitors(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('monitors.index'), false);
    }
}
