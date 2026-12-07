<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Jobs\SendChannelAlertJob;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\StatusPage;
use App\Domain\Monitoring\Notifications\MonitorsPausedByPlanNotification;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34'], 'hooks.slack.com' => ['93.184.216.40']]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ['name' => 'Shop', 'type' => 'http', 'url' => 'https://example.com/', 'check_interval_seconds' => 300, ...$overrides];
    }

    public function test_the_service_reports_what_each_plan_allows(): void
    {
        $limits = app(MonitorPlanLimits::class);
        $free = $this->userOn(SubscriptionPlan::Free);
        $standard = $this->userOn(SubscriptionPlan::Standard);
        $platinum = $this->userOn(SubscriptionPlan::Platinum);

        $this->assertSame([300], $limits->allowedIntervals($free));
        $this->assertSame([180, 300], $limits->allowedIntervals($standard));
        $this->assertSame([60, 180, 300], $limits->allowedIntervals($platinum));
        $this->assertSame([AlertChannelType::Email], $limits->allowedChannelTypes($free));
        $this->assertSame(300, $limits->effectiveInterval(60, SubscriptionPlan::Free));
        $this->assertSame(180, $limits->effectiveInterval(180, SubscriptionPlan::Standard));
        $this->assertSame(300, $limits->effectiveInterval(300, SubscriptionPlan::Premium));
    }

    public function test_a_free_user_cannot_create_more_monitors_than_the_limit(): void
    {
        Queue::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        Monitor::factory()->for($user)->count(2)->create();

        $this->actingAs($user)->get(route('monitors.create'))->assertRedirect(route('monitors.index'))->assertSessionHas('error');
        $this->actingAs($user)->post(route('monitors.store'), $this->payload())->assertRedirect(route('monitors.index'))->assertSessionHas('error');

        $this->assertDatabaseCount('monitors', 2);
        Queue::assertNotPushed(RunMonitorCheckJob::class);
    }

    public function test_paused_and_all_other_monitors_count_toward_the_limit_but_deleted_ones_do_not(): void
    {
        $user = $this->userOn(SubscriptionPlan::Free);
        Monitor::factory()->for($user)->paused()->create();
        Monitor::factory()->for($user)->create()->delete();
        $limits = app(MonitorPlanLimits::class);

        $this->assertTrue($limits->canCreateMonitor($user));

        Monitor::factory()->for($user)->create();
        $this->assertFalse($limits->canCreateMonitor($user));
    }

    public function test_a_higher_plan_lifts_the_limit_and_the_dashboard_shows_the_usage(): void
    {
        Queue::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        Monitor::factory()->for($user)->count(2)->create();

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.index'))
            ->assertOk()
            ->assertSee('2 / 2 monitors (Free plan)')
            ->assertDontSee(route('monitors.create'), false)
            ->assertSee(route('payment.choose'), false);

        $this->putOnPlan($user, SubscriptionPlan::Standard);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('monitors.index'))->assertSee('2 / 10 monitors (Standard plan)')->assertSee(route('monitors.create'), false);
        $this->actingAs($user)->post(route('monitors.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('monitors', 3);
    }

    public function test_the_check_interval_is_limited_by_the_plan_in_validation_and_in_the_form(): void
    {
        Queue::fake();
        $free = $this->userOn(SubscriptionPlan::Free);
        $standard = $this->userOn(SubscriptionPlan::Standard);
        $premium = $this->userOn(SubscriptionPlan::Premium);

        $this->actingAs($free)->post(route('monitors.store'), $this->payload(['check_interval_seconds' => 60]))->assertSessionHasErrors('check_interval_seconds');
        $this->actingAs($free)->post(route('monitors.store'), $this->payload(['check_interval_seconds' => 180]))->assertSessionHasErrors('check_interval_seconds');
        $this->actingAs($standard)->post(route('monitors.store'), $this->payload(['check_interval_seconds' => 60]))->assertSessionHasErrors('check_interval_seconds');
        $this->actingAs($standard)->post(route('monitors.store'), $this->payload(['check_interval_seconds' => 180]))->assertSessionHasNoErrors();
        $this->actingAs($premium)->post(route('monitors.store'), $this->payload(['check_interval_seconds' => 60, 'name' => 'Fast']))->assertSessionHasNoErrors();

        $this->actingAs($free)->get(route('monitors.create'))->assertOk()->assertSee('value="300"', false)->assertDontSee('value="60"', false)->assertDontSee('value="180"', false);
        $this->actingAs($premium)->get(route('monitors.create'))->assertSee('value="60"', false);
    }

    public function test_a_downgrade_slows_the_checks_without_touching_the_stored_interval(): void
    {
        Queue::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        $monitor = Monitor::factory()->for($user)->dueForCheck()->create(['check_interval_seconds' => 60]);

        $this->artisan('monitors:dispatch-due')->assertSuccessful();

        $this->assertSame(60, $monitor->fresh()->check_interval_seconds);
        $this->assertGreaterThanOrEqual(now()->addSeconds(299)->timestamp, $monitor->fresh()->next_check_at->timestamp);
    }

    public function test_status_page_limits_follow_the_plan(): void
    {
        $free = $this->userOn(SubscriptionPlan::Free);
        StatusPage::factory()->for($free)->create();

        $this->actingAs($free)->get(route('status-pages.create'))->assertRedirect(route('status-pages.index'))->assertSessionHas('error');
        $this->actingAs($free)->post(route('status-pages.store'), ['title' => 'Two', 'slug' => 'two-pages', 'is_public' => '1'])->assertRedirect(route('status-pages.index'))->assertSessionHas('error');
        $this->assertDatabaseCount('status_pages', 1);

        $premium = $this->userOn(SubscriptionPlan::Premium);
        StatusPage::factory()->for($premium)->count(4)->create();
        $this->actingAs($premium)->post(route('status-pages.store'), ['title' => 'Fifth', 'slug' => 'fifth-page', 'is_public' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($premium)->post(route('status-pages.store'), ['title' => 'Sixth', 'slug' => 'sixth-page', 'is_public' => '1'])->assertSessionHas('error');
        $this->assertSame(5, StatusPage::where('user_id', $premium->id)->count());

        $platinum = $this->userOn(SubscriptionPlan::Platinum);
        StatusPage::factory()->for($platinum)->count(12)->create();
        $this->assertTrue(app(MonitorPlanLimits::class)->canCreateStatusPage($platinum));
    }

    public function test_alert_channel_types_are_limited_by_the_plan(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $free = $this->userOn(SubscriptionPlan::Free);
        $standard = $this->userOn(SubscriptionPlan::Standard);
        $slack = ['type' => 'slack', 'name' => 'S', 'webhook_url' => 'https://hooks.slack.com/services/T0/B0/abcd'];
        $webhook = ['type' => 'webhook', 'name' => 'W', 'webhook_url' => 'https://example.com/hook'];

        $this->actingAs($free)->post(route('alert-channels.store'), $slack)->assertSessionHasErrors('type');
        $this->actingAs($standard)->post(route('alert-channels.store'), $slack)->assertSessionHasNoErrors();
        $this->actingAs($standard)->post(route('alert-channels.store'), $webhook)->assertSessionHasErrors('type');

        $this->actingAs($free)->get(route('alert-channels.index'))->assertOk()->assertDontSee('value="slack"', false)->assertSee('value="email"', false);
        $this->actingAs($standard)->get(route('alert-channels.index'))->assertSee('value="slack"', false)->assertDontSee('value="webhook"', false);
    }

    public function test_a_channel_the_plan_no_longer_allows_is_marked_and_receives_no_alerts(): void
    {
        Bus::fake([SendChannelAlertJob::class]);
        $user = $this->userOn(SubscriptionPlan::Free);
        $channel = AlertChannel::factory()->for($user)->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/abcd']]);
        $monitor = Monitor::factory()->for($user)->up()->create(['url' => 'http://example.com/']);
        $monitor->alertChannels()->attach($channel);
        Http::fake(['example.com/*' => Http::response('', 503)]);
        Notification::fake();

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('alert-channels.index'))->assertSee('Needs a higher plan');

        $runner = app(MonitorCheckRunner::class);
        $runner->run($monitor->fresh());
        $runner->run($monitor->fresh());
        Bus::assertNotDispatched(SendChannelAlertJob::class);

        $this->putOnPlan($user, SubscriptionPlan::Standard);
        Monitor::whereKey($monitor->id)->update(['status' => 'up', 'consecutive_failures' => 0]);
        $monitor->incidents()->update(['resolved_at' => now()]);
        $runner->run($monitor->fresh());
        $runner->run($monitor->fresh());
        Bus::assertDispatchedTimes(SendChannelAlertJob::class, 1);
    }

    public function test_enforcing_pauses_the_monitors_beyond_the_limit_and_notifies_once(): void
    {
        Notification::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        $monitors = Monitor::factory()->for($user)->up()->count(4)->create()->values();
        $monitors[3]->update(['is_paused' => true]);

        $this->artisan('monitors:enforce-plan-limits')->expectsOutput('1 monitor szüneteltetve, 0 újraindítva.')->assertSuccessful();
        $this->artisan('monitors:enforce-plan-limits')->expectsOutput('0 monitor szüneteltetve, 0 újraindítva.')->assertSuccessful();

        $this->assertSame([false, false, true, true], $monitors->map(fn (Monitor $m): bool => $m->fresh()->is_paused)->all());
        $this->assertSame([false, false, true, false], $monitors->map(fn (Monitor $m): bool => $m->fresh()->paused_by_plan)->all());
        Notification::assertSentToTimes($user, MonitorsPausedByPlanNotification::class, 1);
        Notification::assertSentTo($user, MonitorsPausedByPlanNotification::class, fn (MonitorsPausedByPlanNotification $n): bool => $n->pausedCount === 1 && $n->limit === 2 && $n->planLabel === 'Free');
    }

    public function test_an_upgrade_resumes_only_the_plan_paused_monitors(): void
    {
        Notification::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        $monitors = Monitor::factory()->for($user)->up()->count(4)->create()->values();
        $monitors[1]->update(['is_paused' => true]);
        $this->artisan('monitors:enforce-plan-limits')->assertSuccessful();

        $this->putOnPlan($user, SubscriptionPlan::Standard);
        $this->artisan('monitors:enforce-plan-limits')->expectsOutput('0 monitor szüneteltetve, 2 újraindítva.')->assertSuccessful();

        $this->assertSame([false, true, false, false], $monitors->map(fn (Monitor $m): bool => $m->fresh()->is_paused)->all());
        $this->assertSame([false, false, false, false], $monitors->map(fn (Monitor $m): bool => $m->fresh()->paused_by_plan)->all());
        $this->assertLessThanOrEqual(now()->timestamp, $monitors[2]->fresh()->next_check_at->timestamp);
    }

    public function test_a_plan_paused_monitor_cannot_be_resumed_until_it_fits_the_plan(): void
    {
        Notification::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        $monitors = Monitor::factory()->for($user)->up()->count(3)->create()->values();
        $this->artisan('monitors:enforce-plan-limits')->assertSuccessful();

        $this->actingAs($user)->post(route('monitors.resume', $monitors[2]))->assertSessionHas('error');
        $this->assertTrue($monitors[2]->fresh()->is_paused);

        $this->putOnPlan($user, SubscriptionPlan::Standard);
        $this->actingAs($user)->post(route('monitors.resume', $monitors[2]))->assertSessionHas('success');
        $this->assertFalse($monitors[2]->fresh()->is_paused);
        $this->assertFalse($monitors[2]->fresh()->paused_by_plan);
    }

    public function test_the_enforcement_is_scheduled_hourly_and_the_paused_mail_renders_in_every_language(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('monitors:enforce-plan-limits')->assertSuccessful();

        $user = $this->userOn(SubscriptionPlan::Free, ['name' => 'Anna']);
        foreach (['hu', 'en', 'de', 'fr', 'es', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = (string) (new MonitorsPausedByPlanNotification(3, 2, 'Free'))->toMail($user)->render();

            $this->assertStringNotContainsString('monitoring.plan', $html, $locale);
            $this->assertStringContainsString(route('payment.choose'), $html);
        }
    }

    public function test_the_plan_picker_lists_the_monitoring_features_of_every_plan(): void
    {
        $user = $this->userOn(SubscriptionPlan::Free);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('payment.choose'))
            ->assertOk()
            ->assertSee('2 monitors')
            ->assertSee('10 monitors')
            ->assertSee('50 monitors')
            ->assertSee('150 monitors')
            ->assertSee('Checks every minute')
            ->assertSee('Checks every 3 minutes')
            ->assertSee('Audit of the first 200 sitemap pages')
            ->assertSee('Unlimited status pages')
            ->assertSee('365 days of check history');
    }
}
