<?php

namespace Tests\Feature\Monitoring;

use App\Enums\SubscriptionPlan;
use App\Models\Monitor;
use App\Models\MonitorDailyStat;
use App\Models\MonitorGroup;
use App\Models\MonitorIncident;
use App\Notifications\MonthlyReportNotification;
use App\Services\ReportData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\TestCase;

class MonthlyReportTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00'));
    }

    private function stat(Monitor $monitor, string $date, int $checks, int $failures, ?int $avg): void
    {
        MonitorDailyStat::query()->create([
            'monitor_id' => $monitor->id,
            'date' => $date,
            'checks' => $checks,
            'failures' => $failures,
            'uptime_percent' => $checks === 0 ? 100 : round(($checks - $failures) / $checks * 100, 2),
            'avg_response_ms' => $avg,
        ]);
    }

    public function test_the_report_weights_uptime_by_checks_and_averages_response_time(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $monitor = Monitor::factory()->for($user)->create(['name' => 'Shop']);
        $this->stat($monitor, '2026-11-01', 100, 0, 100);
        $this->stat($monitor, '2026-11-02', 300, 30, 300);
        $this->stat($monitor, '2026-10-31', 100, 10, 50);
        $this->stat($monitor, '2026-12-01', 100, 100, null);

        $data = app(ReportData::class)->forMonth($user, CarbonImmutable::parse('2026-11-15'));

        $this->assertSame('2026-11-01', $data['month']->toDateString());
        $this->assertCount(1, $data['rows']);
        $this->assertSame(92.5, $data['rows'][0]['uptime']);
        $this->assertSame(250, $data['rows'][0]['avg_response_ms']);
        $this->assertSame(90.0, $data['rows'][0]['previous_uptime']);
        $this->assertSame(92.5, $data['summary']['uptime']);
    }

    public function test_incident_downtime_is_clipped_to_the_month(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $monitor = Monitor::factory()->for($user)->create();
        // Október végén kezdődött, november 1-jén 02:00-kor ért véget: csak a novemberi 120 perc számít.
        MonitorIncident::factory()->for($monitor)->create(['started_at' => '2026-10-31 22:00:00', 'resolved_at' => '2026-11-01 02:00:00']);
        MonitorIncident::factory()->for($monitor)->create(['started_at' => '2026-11-10 10:00:00', 'resolved_at' => '2026-11-10 10:30:00']);
        // A hónap után kezdődött: nem tartozik ide.
        MonitorIncident::factory()->for($monitor)->create(['started_at' => '2026-12-02 10:00:00', 'resolved_at' => '2026-12-02 11:00:00']);

        $data = app(ReportData::class)->forMonth($user, CarbonImmutable::parse('2026-11-01'));

        $this->assertSame(2, $data['rows'][0]['incidents']);
        $this->assertSame(150, $data['rows'][0]['downtime_minutes']);
    }

    public function test_the_group_filter_limits_the_rows(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create();
        Monitor::factory()->for($user)->create(['name' => 'In group'])->forceFill(['monitor_group_id' => $group->id])->save();
        Monitor::factory()->for($user)->create(['name' => 'Loose']);
        Monitor::factory()->create(['name' => 'Foreign']);
        $month = CarbonImmutable::parse('2026-11-01');

        $report = app(ReportData::class);

        $this->assertCount(2, $report->forMonth($user, $month)['rows']);
        $this->assertSame(['In group'], array_map(fn (array $row) => $row['monitor']->name, $report->forMonth($user, $month, (string) $group->id)['rows']));
        $this->assertSame(['Loose'], array_map(fn (array $row) => $row['monitor']->name, $report->forMonth($user, $month, 'none')['rows']));
    }

    public function test_the_report_page_renders_for_agency_plans_and_prompts_an_upgrade_otherwise(): void
    {
        $premium = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($premium)->create(['name' => 'Shop']);

        $this->actingAs($premium)->withHeader('Accept-Language', 'en')->get(route('reports.show', '2026-11'))
            ->assertOk()->assertSee('Report – November 2026')->assertSee('Shop');

        $this->actingAs($this->userOn(SubscriptionPlan::Standard))->get(route('reports.show', '2026-11'))
            ->assertOk()->assertSee(__('monitoring.reports.upgrade_title'))->assertDontSee('Shop');
    }

    public function test_the_report_page_rejects_bad_months_and_foreign_groups(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $foreign = MonitorGroup::factory()->create();

        $this->actingAs($user)->get(route('reports.show', '2027-03'))->assertNotFound();
        $this->actingAs($user)->get(route('reports.show', '2026-13'))->assertNotFound();
        $this->actingAs($user)->get(route('reports.show', ['month' => '2026-11', 'group' => $foreign->id]))->assertNotFound();
        $this->actingAs($user)->get(route('reports.show', ['month' => '2026-11', 'group' => 'none']))->assertOk();
    }

    public function test_the_command_sends_one_mail_per_non_empty_scope_to_agency_users_only(): void
    {
        Notification::fake();
        $agency = $this->userOn(SubscriptionPlan::Platinum);
        $group = MonitorGroup::factory()->for($agency)->create(['name' => 'Acme']);
        MonitorGroup::factory()->for($agency)->create(['name' => 'Empty group']);
        Monitor::factory()->for($agency)->create()->forceFill(['monitor_group_id' => $group->id])->save();
        Monitor::factory()->for($agency)->create();
        $standard = $this->userOn(SubscriptionPlan::Standard);
        Monitor::factory()->for($standard)->create();

        $this->artisan('monitors:send-monthly-reports')->assertSuccessful();

        Notification::assertSentToTimes($agency, MonthlyReportNotification::class, 2);
        Notification::assertNotSentTo($standard, MonthlyReportNotification::class);
    }

    public function test_a_user_who_turned_the_monthly_report_off_gets_no_email(): void
    {
        Notification::fake();
        $optedOut = $this->userOn(SubscriptionPlan::Premium);
        $optedOut->forceFill(['monthly_report_enabled' => false])->save();
        Monitor::factory()->for($optedOut)->create();
        $subscribed = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($subscribed)->create();

        $this->artisan('monitors:send-monthly-reports')->assertSuccessful();

        Notification::assertNotSentTo($optedOut, MonthlyReportNotification::class);
        Notification::assertSentTo($subscribed, MonthlyReportNotification::class);
    }

    public function test_the_command_defaults_to_the_previous_month_and_rejects_a_bad_month(): void
    {
        Notification::fake();
        $agency = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($agency)->create();

        $this->artisan('monitors:send-monthly-reports')->expectsOutputToContain('2026-11')->assertSuccessful();
        $this->artisan('monitors:send-monthly-reports', ['--month' => 'nonsense'])->assertFailed();
    }

    public function test_the_notification_mail_lists_the_monitors_and_links_to_the_report(): void
    {
        $mail = (new MonthlyReportNotification('November 2026', 'Acme', ['Shop: 99.90% · Incidents: 1'], 'https://example.com/reports/2026-11'))
            ->toMail($this->userOn(SubscriptionPlan::Premium));

        $this->assertStringContainsString('Acme', $mail->subject);
        $this->assertStringContainsString('Shop: 99.90%', (string) $mail->render());
    }
}
