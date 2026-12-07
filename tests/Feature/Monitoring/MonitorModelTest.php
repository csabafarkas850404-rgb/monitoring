<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Models\MonitorAuditIssue;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Domain\Monitoring\Models\StatusPage;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitorModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_a_pending_http_monitor_with_defaults(): void
    {
        $monitor = Monitor::factory()->create();

        $this->assertSame(MonitorType::Http, $monitor->type);
        $this->assertSame(MonitorStatus::Pending, $monitor->status);
        $this->assertSame(200, $monitor->expected_status_min);
        $this->assertSame(399, $monitor->expected_status_max);
        $this->assertFalse($monitor->is_paused);
        $this->assertNull($monitor->health_score);
    }

    public function test_tcp_port_state_uses_host_and_port_instead_of_url(): void
    {
        $monitor = Monitor::factory()->tcpPort(5432)->create();

        $this->assertSame(MonitorType::TcpPort, $monitor->type);
        $this->assertFalse($monitor->type->usesUrl());
        $this->assertNull($monitor->url);
        $this->assertNotNull($monitor->host);
        $this->assertSame(5432, $monitor->port);
    }

    public function test_system_managed_fields_are_not_mass_assignable(): void
    {
        $this->expectException(MassAssignmentException::class);

        (new Monitor)->fill([
            'name' => 'Example',
            'user_id' => User::factory()->create()->id,
            'status' => MonitorStatus::Down,
            'consecutive_failures' => 9,
            'health_score' => 5,
            'next_check_at' => now(),
        ]);
    }

    public function test_a_monitor_created_through_the_user_relation_keeps_system_defaults(): void
    {
        $owner = User::factory()->create();

        $monitor = new Monitor;
        $monitor->fill([
            'name' => 'Example',
            'type' => MonitorType::Http,
            'url' => 'https://example.com',
        ]);
        $monitor->user()->associate($owner);
        $monitor->save();
        $monitor->refresh();

        $this->assertSame($owner->id, $monitor->user_id);
        $this->assertSame(MonitorStatus::Pending, $monitor->status);
        $this->assertSame(0, $monitor->consecutive_failures);
        $this->assertNull($monitor->health_score);
        $this->assertNull($monitor->next_check_at);
    }

    public function test_it_exposes_open_incident_and_latest_audit(): void
    {
        $monitor = Monitor::factory()->down()->create();
        MonitorIncident::factory()->for($monitor)->resolved()->create(['started_at' => now()->subDay()]);
        $open = MonitorIncident::factory()->for($monitor)->create();
        MonitorAudit::factory()->for($monitor)->create(['ran_at' => now()->subDay(), 'score' => 50]);
        $latest = MonitorAudit::factory()->for($monitor)->create(['ran_at' => now(), 'score' => 90]);

        $monitor->refresh();

        $this->assertTrue($monitor->isDown());
        $this->assertTrue($monitor->openIncident->is($open));
        $this->assertTrue($open->isOpen());
        $this->assertTrue($monitor->latestAudit->is($latest));
    }

    public function test_audit_issues_cast_category_and_severity_and_belong_to_the_audit(): void
    {
        $audit = MonitorAudit::factory()->create();
        $issue = MonitorAuditIssue::factory()->for($audit, 'audit')->create(['message_params' => ['length' => 12]]);

        $issue->refresh();

        $this->assertSame('seo', $issue->category->value);
        $this->assertSame('warning', $issue->severity->value);
        $this->assertSame(['length' => 12], $issue->message_params);
        $this->assertTrue($audit->issues->first()->is($issue));
    }

    public function test_deleting_a_monitor_soft_deletes_it_and_deleting_the_user_removes_everything(): void
    {
        $monitor = Monitor::factory()->create();
        MonitorCheckResult::factory()->for($monitor)->count(2)->create();
        MonitorIncident::factory()->for($monitor)->create();

        $monitor->delete();

        $this->assertSoftDeleted($monitor);
        $this->assertSame(2, MonitorCheckResult::count());

        $monitor->user->forceDelete();

        $this->assertDatabaseCount('monitors', 0);
        $this->assertDatabaseCount('monitor_check_results', 0);
        $this->assertDatabaseCount('monitor_incidents', 0);
    }

    public function test_monitors_link_to_alert_channels_and_status_pages_through_pivots(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();
        $channel = AlertChannel::factory()->for($user)->create();
        $page = StatusPage::factory()->for($user)->create();

        $monitor->alertChannels()->attach($channel);
        $monitor->statusPages()->attach($page, ['sort_order' => 2, 'display_name' => 'Webshop']);

        $this->assertTrue($channel->monitors->first()->is($monitor));
        $this->assertSame('Webshop', $page->monitors->first()->pivot->display_name);
    }

    public function test_alert_channel_config_is_stored_encrypted_and_hidden_from_serialization(): void
    {
        $channel = AlertChannel::factory()->slack()->create();

        $raw = (string) \DB::table('alert_channels')->where('id', $channel->id)->value('config');

        $this->assertStringNotContainsString('hooks.slack.com', $raw);
        $this->assertStringContainsString('hooks.slack.com', $channel->fresh()->config['webhook_url']);
        $this->assertArrayNotHasKey('config', $channel->toArray());
    }

    public function test_status_page_password_is_hashed_and_hidden(): void
    {
        $page = StatusPage::factory()->passwordProtected('secret-password')->create();

        $this->assertTrue($page->isPasswordProtected());
        $this->assertNotSame('secret-password', $page->password_hash);
        $this->assertTrue(\Hash::check('secret-password', $page->password_hash));
        $this->assertArrayNotHasKey('password_hash', $page->toArray());
        $this->assertFalse(StatusPage::factory()->create()->isPasswordProtected());
    }
}
