<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorGroup;
use App\Domain\Monitoring\Models\ReportShare;
use App\Domain\Monitoring\Notifications\MonthlyReportNotification;
use App\Domain\Monitoring\Services\ReportData;
use App\Domain\Monitoring\Services\ReportPdf;
use App\Enums\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\TestCase;

class ReportShareTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00'));
    }

    public function test_the_owner_issues_a_link_that_is_stored_hashed_and_shown_once(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);

        $response = $this->actingAs($user)->post(route('report-shares.store'))->assertRedirect();
        $url = (string) session('report_share_url');

        $share = ReportShare::query()->firstOrFail();
        $token = basename($url);
        $this->assertSame(40, strlen($token));
        $this->assertSame(hash('sha256', $token), $share->token_hash);
        $this->assertNull($share->monitor_group_id);
        $this->assertStringContainsString($url, $this->actingAs($user)->get($response->headers->get('Location'))->getContent());
        // A következő oldalbetöltésnél a nyers link már nem látszik.
        $this->actingAs($user)->get(route('reports.show', '2026-11'))->assertDontSee($url, false);
    }

    public function test_a_group_share_needs_the_users_own_group_and_an_agency_plan(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create();

        $this->actingAs($user)->post(route('report-shares.store'), ['group' => MonitorGroup::factory()->create()->id])->assertNotFound();
        $this->actingAs($user)->post(route('report-shares.store'), ['group' => $group->id])->assertRedirect();
        $this->assertSame($group->id, ReportShare::query()->firstOrFail()->monitor_group_id);

        $this->actingAs($this->userOn(SubscriptionPlan::Standard))->post(route('report-shares.store'))->assertForbidden();
    }

    public function test_anyone_with_the_link_sees_only_the_shared_scope_read_only(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create(['name' => 'Acme']);
        Monitor::factory()->for($user)->create(['name' => 'Acme shop'])->forceFill(['monitor_group_id' => $group->id])->save();
        Monitor::factory()->for($user)->create(['name' => 'Other client site']);
        [, $token] = ReportShare::issue($user, $group);

        $this->withHeader('Accept-Language', 'en')->get(route('shared-reports.show', $token))
            ->assertOk()
            ->assertSee('Acme shop')->assertDontSee('Other client site')
            ->assertSee('noindex', false)
            ->assertDontSee('report-shares', false)
            ->assertDontSee(__('monitoring.reports.share_title'));
        $this->assertNotNull(ReportShare::query()->firstOrFail()->last_used_at);
    }

    public function test_unknown_tokens_revoked_links_and_lapsed_plans_answer_404(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        [$share, $token] = ReportShare::issue($user, null);

        $this->get(route('shared-reports.show', str_repeat('a', 40)))->assertNotFound();
        $this->get('/shared/reports/short')->assertNotFound();
        $this->get(route('shared-reports.show', ['token' => $token, 'month' => '2027-05']))->assertNotFound();

        $this->actingAs($user)->delete(route('report-shares.destroy', $share))->assertRedirect();
        $this->get(route('shared-reports.show', $token))->assertNotFound();

        [, $second] = ReportShare::issue($user, null);
        $this->get(route('shared-reports.show', $second))->assertOk();
        $this->putOnPlan($user, SubscriptionPlan::Standard);
        $this->get(route('shared-reports.show', $second))->assertNotFound();
    }

    public function test_only_the_owner_can_revoke_a_share(): void
    {
        $share = ReportShare::factory()->create();

        $this->actingAs($this->userOn(SubscriptionPlan::Premium))->delete(route('report-shares.destroy', $share))->assertForbidden();

        $this->assertDatabaseHas('report_shares', ['id' => $share->id]);
    }

    public function test_deleting_a_group_removes_its_shares(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        $group = MonitorGroup::factory()->for($user)->create();
        ReportShare::issue($user, $group);

        $group->delete();

        $this->assertSame(0, ReportShare::query()->count());
    }

    public function test_the_owner_downloads_the_pdf_and_others_cannot(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($user)->create(['name' => 'Shop']);

        $response = $this->actingAs($user)->get(route('reports.pdf', '2026-11'));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('report-2026-11.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->actingAs($this->userOn(SubscriptionPlan::Standard))->get(route('reports.pdf', '2026-11'))->assertForbidden();
        $this->actingAs($user)->get(route('reports.pdf', '2027-01'))->assertNotFound();
    }

    public function test_the_shared_link_also_serves_the_pdf(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($user)->create();
        [, $token] = ReportShare::issue($user, null);

        $this->get(route('shared-reports.pdf', $token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_pdf_service_renders_hungarian_text_and_falls_back_to_english_for_arabic(): void
    {
        $user = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($user)->create();
        $data = app(ReportData::class)->forMonth($user, CarbonImmutable::parse('2026-11-01'));

        $service = app(ReportPdf::class);
        $locale = app()->getLocale();

        $this->assertStringStartsWith('%PDF', $service->render($data, null, 'hu'));
        $this->assertStringStartsWith('%PDF', $service->render($data, null, 'ar'));
        $this->assertSame($locale, app()->getLocale(), 'A nyelv a renderelés után visszaáll.');
        $this->assertSame('report-2026-11-Acme-Kft.pdf', $service->filename(CarbonImmutable::parse('2026-11-01'), MonitorGroup::factory()->make(['name' => 'Acme Kft.'])));
    }

    public function test_the_monthly_mail_attaches_the_pdf(): void
    {
        Cache::flush();
        $user = $this->userOn(SubscriptionPlan::Premium);
        Monitor::factory()->for($user)->create(['name' => 'Shop']);

        $mail = (new MonthlyReportNotification('November 2026', null, ['Shop: 99%'], 'https://example.com/r', '2026-11', 'none'))->toMail($user);

        $this->assertCount(1, $mail->rawAttachments);
        $this->assertSame('application/pdf', $mail->rawAttachments[0]['options']['mime']);
        $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);

        Notification::fake();
        $this->artisan('monitors:send-monthly-reports')->assertSuccessful();
        Notification::assertSentTo($user, MonthlyReportNotification::class, fn ($n) => $n->pdfMonth === '2026-11' && $n->groupFilter === 'none');
    }
}
