<?php

namespace Tests\Feature;

use App\Enums\AppealStatus;
use App\Enums\ReportPriority;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\AppealDecisionNotification;
use App\Notifications\ReportOutcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_renders_reports_without_ai_triage(): void
    {
        $admin = User::factory()->admin()->create();
        UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);

        $response = $this->actingAs($admin)->get('/admin/reports');

        $response->assertOk();
        $response->assertSee(__('admin.reports.ai_pending'));
    }

    public function test_index_renders_a_triaged_report_with_its_priority_badge(): void
    {
        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Harassment,
        ]);
        $report->ai_priority = ReportPriority::Critical;
        $report->ai_summary = 'Teszt összegzés.';
        $report->save();

        $response = $this->actingAs($admin)->get('/admin/reports');

        $response->assertOk();
        $response->assertSee(ReportPriority::Critical->label());
    }

    public function test_critical_priority_reports_are_sorted_before_lower_priority_ones(): void
    {
        $admin = User::factory()->admin()->create();

        $low = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);
        $low->ai_priority = ReportPriority::Low;
        $low->save();

        $critical = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Harassment,
        ]);
        $critical->ai_priority = ReportPriority::Critical;
        $critical->save();

        $response = $this->actingAs($admin)->get('/admin/reports');
        $response->assertOk();

        $content = $response->getContent();
        $criticalLinkPos = strpos($content, route('admin.reports.show', $critical->id));
        $lowLinkPos = strpos($content, route('admin.reports.show', $low->id));

        $this->assertNotFalse($criticalLinkPos);
        $this->assertNotFalse($lowLinkPos);
        $this->assertLessThan($lowLinkPos, $criticalLinkPos, 'A critical priorítású jelentésnek a low előtt kell megjelennie.');
    }

    public function test_draft_appeal_response_prefills_the_textarea_on_success(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Sajnáljuk, de a döntés végleges.'],
                ],
            ], 200),
        ]);

        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);
        $appeal = UserReportAppeal::create([
            'user_id' => $report->reported_user_id,
            'user_report_id' => $report->id,
            'message' => 'Kérem vizsgálják felül.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.appeals.draft', $appeal->id), [
            'decision' => 'deny',
        ]);

        $response->assertRedirect(route('admin.reports.index', ['tab' => 'appeals']));
        $response->assertSessionHas('ai_draft_appeal_id', $appeal->id);
        $response->assertSessionHas('ai_draft_text', 'Sajnáljuk, de a döntés végleges.');

        $follow = $this->get(route('admin.reports.index', ['tab' => 'appeals']));
        $follow->assertSee('Sajnáljuk, de a döntés végleges.');
    }

    public function test_draft_appeal_response_flashes_an_error_without_ai_configured(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);
        $appeal = UserReportAppeal::create([
            'user_id' => $report->reported_user_id,
            'user_report_id' => $report->id,
            'message' => 'Kérem vizsgálják felül.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.appeals.draft', $appeal->id), [
            'decision' => 'approve',
        ]);

        $response->assertRedirect(route('admin.reports.index', ['tab' => 'appeals']));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('ai_draft_text');
    }

    public function test_translate_appeal_response_prefills_the_textarea_with_the_users_locale(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Sorry, the decision is final.'],
                ],
            ], 200),
        ]);

        $admin = User::factory()->admin()->create();
        $reportedUser = User::factory()->create(['locale' => 'en']);
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $reportedUser->id,
            'reason' => ReportReason::Spam,
        ]);
        $appeal = UserReportAppeal::create([
            'user_id' => $reportedUser->id,
            'user_report_id' => $report->id,
            'message' => 'Please review this.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.appeals.translate', $appeal->id), [
            'admin_response' => 'Sajnáljuk, de a döntés végleges.',
        ]);

        $response->assertRedirect(route('admin.reports.index', ['tab' => 'appeals']));
        $response->assertSessionHas('ai_draft_appeal_id', $appeal->id);
        $response->assertSessionHas('ai_draft_text', 'Sorry, the decision is final.');

        Http::assertSent(function (Request $request) {
            return $request['messages'][0]['content'] === 'Sajnáljuk, de a döntés végleges.'
                && str_contains($request['system'], 'angol');
        });
    }

    public function test_translate_appeal_response_flashes_an_error_without_ai_configured(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $admin = User::factory()->admin()->create();
        $reportedUser = User::factory()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $reportedUser->id,
            'reason' => ReportReason::Spam,
        ]);
        $appeal = UserReportAppeal::create([
            'user_id' => $reportedUser->id,
            'user_report_id' => $report->id,
            'message' => 'Kérem vizsgálják felül.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.appeals.translate', $appeal->id), [
            'admin_response' => 'Sajnáljuk, de a döntés végleges.',
        ]);

        $response->assertRedirect(route('admin.reports.index', ['tab' => 'appeals']));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('ai_draft_text');
    }

    public function test_triage_sets_ai_priority_and_summary_and_flashes_success(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => '{"priority": "high", "summary": "Ismételt zaklatásra utaló minta."}'],
                ],
            ], 200),
        ]);

        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Harassment,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.triage', $report->id));

        $response->assertRedirect(route('admin.reports.show', $report->id));
        $response->assertSessionHas('success');
        $report->refresh();
        $this->assertSame(ReportPriority::High, $report->ai_priority);
        $this->assertSame('Ismételt zaklatásra utaló minta.', $report->ai_summary);
    }

    public function test_triage_flashes_an_error_without_ai_configured(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.reports.triage', $report->id));

        $response->assertRedirect(route('admin.reports.show', $report->id));
        $response->assertSessionHas('error');
        $this->assertNull($report->fresh()->ai_priority);
    }

    public function test_show_renders_a_triage_button_when_ai_priority_is_missing(): void
    {
        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);

        $response = $this->actingAs($admin)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertSee(__('admin.reports.ai_triage_button'));
    }

    public function test_show_renders_the_ai_summary_when_present(): void
    {
        $admin = User::factory()->admin()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Other,
        ]);
        $report->ai_priority = ReportPriority::Medium;
        $report->ai_summary = 'Egyedi teszt-összegzés szövege.';
        $report->save();

        $response = $this->actingAs($admin)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertSee('Egyedi teszt-összegzés szövege.');
    }

    public function test_dismissing_a_report_notifies_the_reporter_and_does_not_suspend_anyone(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();

        $this->actingAs($admin)->post(route('admin.reports.dismiss', $report->id))
            ->assertRedirect(route('admin.reports.index'))
            ->assertSessionHas('success', __('admin.reports.dismissed'));

        $this->assertSame(ReportStatus::Dismissed, $report->fresh()->status);
        $this->assertNull($report->reportedUser->fresh()->suspended_at);
        Notification::assertSentTo($report->reporter, ReportOutcomeNotification::class, fn ($notification) => $notification->outcome === ReportStatus::Dismissed);
        Notification::assertNotSentTo($report->reportedUser, AccountSuspendedNotification::class);
    }

    public function test_actioning_a_report_suspends_the_reported_user_and_notifies_both_sides(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();

        $this->actingAs($admin)->post(route('admin.reports.action', $report->id), ['resolution_note' => 'Ismételt spam.'])
            ->assertSessionHas('success', __('admin.reports.actioned'));

        $this->assertSame(ReportStatus::Actioned, $report->fresh()->status);
        $reportedUser = $report->reportedUser->fresh();
        $this->assertNotNull($reportedUser->suspended_at);
        $this->assertSame($report->id, $reportedUser->suspended_by_report_id);
        Notification::assertSentTo($report->reporter, ReportOutcomeNotification::class, fn ($notification) => $notification->outcome === ReportStatus::Actioned);
        Notification::assertSentTo($reportedUser, AccountSuspendedNotification::class, fn ($notification) => $notification->reason === ReportReason::Spam->label());
    }

    public function test_actioning_a_report_requires_a_resolution_note(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();

        $this->actingAs($admin)->post(route('admin.reports.action', $report->id), ['resolution_note' => ''])
            ->assertSessionHasErrors('resolution_note');

        $this->assertNull($report->reportedUser->fresh()->suspended_at);
        Notification::assertNothingSent();
    }

    public function test_approving_an_appeal_lifts_the_suspension_and_notifies_the_user(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $appeal = $this->pendingAppealOfSuspendedUser();

        $this->actingAs($admin)->post(route('admin.reports.appeals.approve', $appeal->id), ['admin_response' => 'Tévedés volt, elnézést.'])
            ->assertRedirect(route('admin.reports.index', ['tab' => 'appeals']));

        $this->assertSame(AppealStatus::Approved, $appeal->fresh()->status);
        $this->assertNull($appeal->user->fresh()->suspended_at);
        Notification::assertSentTo($appeal->user, AppealDecisionNotification::class, fn ($notification) => $notification->approved && $notification->adminResponse === 'Tévedés volt, elnézést.');
    }

    public function test_denying_an_appeal_keeps_the_suspension_and_notifies_the_user(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $appeal = $this->pendingAppealOfSuspendedUser();

        $this->actingAs($admin)->post(route('admin.reports.appeals.deny', $appeal->id))
            ->assertSessionHas('success', __('admin.reports.appeal_denied'));

        $this->assertSame(AppealStatus::Denied, $appeal->fresh()->status);
        $this->assertNotNull($appeal->user->fresh()->suspended_at);
        Notification::assertSentTo($appeal->user, AppealDecisionNotification::class, fn ($notification) => ! $notification->approved && $notification->adminResponse === null);
    }

    public function test_an_already_decided_report_cannot_be_decided_again(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();

        $this->actingAs($admin)->post(route('admin.reports.action', $report->id), ['resolution_note' => 'Spam.']);
        $suspendedAt = $report->reportedUser->fresh()->suspended_at;

        $this->actingAs($admin)->post(route('admin.reports.dismiss', $report->id))
            ->assertSessionHas('error', __('admin.reports.already_decided'));
        $this->actingAs($admin)->post(route('admin.reports.action', $report->id), ['resolution_note' => 'Még egyszer.'])
            ->assertSessionHas('error', __('admin.reports.already_decided'));

        $this->assertSame(ReportStatus::Actioned, $report->fresh()->status);
        $this->assertSame('Spam.', $report->fresh()->resolution_note);
        $this->assertEquals($suspendedAt, $report->reportedUser->fresh()->suspended_at);
        Notification::assertSentToTimes($report->reporter, ReportOutcomeNotification::class, 1);
        Notification::assertSentToTimes($report->reportedUser, AccountSuspendedNotification::class, 1);
    }

    public function test_an_already_decided_appeal_cannot_be_decided_again(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $appeal = $this->pendingAppealOfSuspendedUser();

        $this->actingAs($admin)->post(route('admin.reports.appeals.deny', $appeal->id));
        $this->actingAs($admin)->post(route('admin.reports.appeals.approve', $appeal->id))
            ->assertSessionHas('error', __('admin.reports.already_decided'));

        $this->assertSame(AppealStatus::Denied, $appeal->fresh()->status);
        $this->assertNotNull($appeal->user->fresh()->suspended_at);
        Notification::assertSentToTimes($appeal->user, AppealDecisionNotification::class, 1);
    }

    /**
     * A fellebbezés a beadáskori felfüggesztő jelentésre szól: ha a fiókot azóta egy MÁSIK
     * jelentés alapján függesztették fel, a jóváhagyás nem oldhatja fel azt is.
     */
    public function test_approving_an_appeal_keeps_a_suspension_caused_by_another_report(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $appeal = $this->pendingAppealOfSuspendedUser();
        $laterReport = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $appeal->user_id,
            'reason' => ReportReason::Harassment,
            'status' => ReportStatus::Actioned,
        ]);
        $appeal->user->forceFill(['suspended_by_report_id' => $laterReport->id])->save();

        $response = $this->actingAs($admin)->post(route('admin.reports.appeals.approve', $appeal->id));

        $response->assertSessionHas('warning', __('admin.reports.appeal_approved_still_suspended', ['report' => $laterReport->id]));
        $this->assertSame(AppealStatus::Approved, $appeal->fresh()->status);
        $user = $appeal->user->fresh();
        $this->assertNotNull($user->suspended_at);
        $this->assertSame($laterReport->id, $user->suspended_by_report_id);
        Notification::assertSentTo($appeal->user, AppealDecisionNotification::class, fn ($notification) => $notification->approved && $notification->stillSuspended);
    }

    public function test_actioning_a_report_against_a_deleted_account_changes_nothing(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();
        $report->reportedUser->forceFill(['deleted_at' => now()])->save();

        $response = $this->actingAs($admin)->post(route('admin.reports.action', $report->id), ['resolution_note' => 'Ismételt spam.']);

        $response->assertRedirect(route('admin.reports.show', $report->id));
        $response->assertSessionHas('error', __('admin.reports.reported_account_deleted'));
        $this->assertSame(ReportStatus::Pending, $report->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_a_report_of_a_deleted_reporter_can_still_be_dismissed(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $report = $this->pendingReport();
        $report->reporter->forceFill(['deleted_at' => now()])->save();

        $response = $this->actingAs($admin)->post(route('admin.reports.dismiss', $report->id));

        $response->assertSessionHas('success', __('admin.reports.dismissed'));
        $this->assertSame(ReportStatus::Dismissed, $report->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_the_appeal_of_a_deleted_account_cannot_be_decided(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $appeal = $this->pendingAppealOfSuspendedUser();
        $appeal->user->forceFill(['deleted_at' => now()])->save();

        $approve = $this->actingAs($admin)->post(route('admin.reports.appeals.approve', $appeal->id));
        $deny = $this->actingAs($admin)->post(route('admin.reports.appeals.deny', $appeal->id));

        $approve->assertSessionHas('error', __('admin.reports.appeal_account_deleted'));
        $deny->assertSessionHas('error', __('admin.reports.appeal_account_deleted'));
        $this->assertSame(AppealStatus::Pending, $appeal->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_a_regular_user_cannot_moderate_reports(): void
    {
        Notification::fake();
        $report = $this->pendingReport();

        $this->actingAs(User::factory()->create())->post(route('admin.reports.action', $report->id), ['resolution_note' => 'x'])
            ->assertForbidden();

        $this->assertNull($report->reportedUser->fresh()->suspended_at);
    }

    private function pendingReport(): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ])->load('reporter', 'reportedUser');
    }

    private function pendingAppealOfSuspendedUser(): UserReportAppeal
    {
        $report = $this->pendingReport();
        $report->reportedUser->forceFill(['suspended_at' => now(), 'suspended_by_report_id' => $report->id])->save();

        return UserReportAppeal::create([
            'user_id' => $report->reported_user_id,
            'user_report_id' => $report->id,
            'message' => 'Kérem a felülvizsgálatot.',
        ])->load('user');
    }
}
