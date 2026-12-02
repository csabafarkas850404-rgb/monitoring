<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Jobs\TriageUserReportJob;
use App\Models\User;
use App\Models\UserReport;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

class UserSafetyServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserSafetyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(UserSafetyService::class);
    }

    public function test_block_creates_a_block_row(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $this->service->block($blocker->id, $blocked->id);

        $this->assertDatabaseHas('user_blocks', [
            'blocker_id' => $blocker->id,
            'blocked_id' => $blocked->id,
        ]);
    }

    public function test_block_is_idempotent(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $this->service->block($blocker->id, $blocked->id);
        $this->service->block($blocker->id, $blocked->id);

        $this->assertDatabaseCount('user_blocks', 1);
    }

    public function test_block_rejects_blocking_yourself(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->block($user->id, $user->id);
    }

    public function test_unblock_removes_the_block_row(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();
        $this->service->block($blocker->id, $blocked->id);

        $this->service->unblock($blocker->id, $blocked->id);

        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_is_blocked_is_true_in_either_direction(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->service->block($userA->id, $userB->id);

        $this->assertTrue($this->service->isBlocked($userA->id, $userB->id));
        $this->assertTrue($this->service->isBlocked($userB->id, $userA->id));
    }

    /**
     * Az isBlocked() a cache-elt letiltási listából dönt - egy letiltásnak
     * azonnal érvényesülnie kell, akkor is, ha a lista már a cache-ben volt.
     */
    public function test_is_blocked_reflects_a_new_block_even_after_the_result_was_cached(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->assertFalse($this->service->isBlocked($userA->id, $userB->id));

        $this->service->block($userB->id, $userA->id);

        $this->assertTrue($this->service->isBlocked($userA->id, $userB->id));
    }

    public function test_is_blocked_reflects_an_unblock_even_after_the_result_was_cached(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->service->block($userA->id, $userB->id);
        $this->assertTrue($this->service->isBlocked($userB->id, $userA->id));

        $this->service->unblock($userA->id, $userB->id);

        $this->assertFalse($this->service->isBlocked($userB->id, $userA->id));
    }

    public function test_is_blocked_is_false_without_a_block(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->assertFalse($this->service->isBlocked($userA->id, $userB->id));
    }

    /**
     * Mindkét irányú blokkolást egyetlen lekérdezéssel adja vissza - lásd
     * DiscoverController::list(), ami ezzel váltotta ki a candidate-enkénti
     * isBlocked()-hívást (N+1).
     */
    public function test_blocked_user_ids_returns_both_directions_in_one_call(): void
    {
        $user = User::factory()->create();
        $blockedByMe = User::factory()->create();
        $blockedMe = User::factory()->create();
        $unrelated = User::factory()->create();

        $this->service->block($user->id, $blockedByMe->id);
        $this->service->block($blockedMe->id, $user->id);

        $ids = $this->service->blockedUserIds($user->id);

        $this->assertTrue($ids->contains($blockedByMe->id));
        $this->assertTrue($ids->contains($blockedMe->id));
        $this->assertFalse($ids->contains($unrelated->id));
        $this->assertFalse($ids->contains($user->id));
    }

    public function test_blocked_user_ids_is_empty_without_any_blocks(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($this->service->blockedUserIds($user->id)->isEmpty());
    }

    public function test_report_creates_a_report_row(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = $this->service->report($reporter->id, $reported->id, ReportReason::Harassment, 'Zaklató üzenetek.');

        $this->assertDatabaseHas('user_reports', [
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'reason' => ReportReason::Harassment->value,
            'description' => 'Zaklató üzenetek.',
            'status' => 'pending',
        ]);
        $this->assertSame(ReportReason::Harassment, $report->reason);
    }

    /**
     * Az AI-priorizálás SZÁNDÉKOSAN NEM itt indul automatikusan - lásd
     * App\Jobs\TriageUserReportJob docblockja: az admin gombnyomásra
     * indítja a jelentés show oldalán (App\Http\Controllers\Admin\
     * AdminReportController::triage()), lásd AdminReportControllerTest.
     */
    public function test_report_does_not_dispatch_the_ai_triage_job(): void
    {
        Queue::fake();

        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $this->service->report($reporter->id, $reported->id, ReportReason::Harassment);

        Queue::assertNotPushed(TriageUserReportJob::class);
    }

    public function test_report_allows_multiple_reports_from_the_same_reporter(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $this->service->report($reporter->id, $reported->id, ReportReason::Spam);
        $this->service->report($reporter->id, $reported->id, ReportReason::FakeProfile);

        $this->assertDatabaseCount('user_reports', 2);
    }

    public function test_report_rejects_reporting_yourself(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->report($user->id, $user->id, ReportReason::Other);
    }

    public function test_an_underage_report_restricts_the_reported_user_immediately(): void
    {
        config(['moderation.auto_restrict_threshold' => 3]);
        $reported = User::factory()->create();

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Underage);

        $this->assertNotNull($reported->fresh()->restricted_at);
    }

    public function test_reports_from_fewer_distinct_reporters_than_the_threshold_do_not_restrict(): void
    {
        config(['moderation.auto_restrict_threshold' => 3, 'moderation.auto_restrict_window_days' => 7]);
        $reported = User::factory()->create();

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);
        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Harassment);

        $this->assertNull($reported->fresh()->restricted_at);
    }

    public function test_reports_from_the_threshold_number_of_distinct_reporters_restrict_the_user(): void
    {
        config(['moderation.auto_restrict_threshold' => 3, 'moderation.auto_restrict_window_days' => 7]);
        $reported = User::factory()->create();

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);
        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Harassment);
        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::FakeProfile);

        $this->assertNotNull($reported->fresh()->restricted_at);
    }

    /**
     * Egyetlen rosszindulatú jelentő tömeges jelentéssel ne tudjon
     * auto-korlátozást kiváltani - a küszöb a különböző jelentők száma.
     */
    public function test_repeated_reports_from_one_reporter_count_once_towards_the_threshold(): void
    {
        config(['moderation.auto_restrict_threshold' => 3, 'moderation.auto_restrict_window_days' => 7]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $this->service->report($reporter->id, $reported->id, ReportReason::Spam);
        $this->service->report($reporter->id, $reported->id, ReportReason::Harassment);
        $this->service->report($reporter->id, $reported->id, ReportReason::FakeProfile);

        $this->assertNull($reported->fresh()->restricted_at);
    }

    public function test_dismissed_reports_do_not_count_towards_the_threshold(): void
    {
        config(['moderation.auto_restrict_threshold' => 3, 'moderation.auto_restrict_window_days' => 7]);
        $reported = User::factory()->create();
        foreach (range(1, 2) as $i) {
            UserReport::create([
                'reporter_id' => User::factory()->create()->id,
                'reported_user_id' => $reported->id,
                'reason' => ReportReason::Spam,
                'status' => ReportStatus::Dismissed,
            ]);
        }

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);

        $this->assertNull($reported->fresh()->restricted_at);
    }

    public function test_reports_older_than_the_window_do_not_count_towards_the_threshold(): void
    {
        config(['moderation.auto_restrict_threshold' => 3, 'moderation.auto_restrict_window_days' => 7]);
        $reported = User::factory()->create();
        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);
        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);
        $this->travel(8)->days();

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Spam);

        $this->assertNull($reported->fresh()->restricted_at);
    }

    /**
     * A felfüggesztés erősebb a korlátozásnál - egy újabb jelentés nem
     * írja felül korlátozásra (lásd restrict()).
     */
    public function test_an_underage_report_against_a_suspended_user_does_not_restrict_them(): void
    {
        $reported = User::factory()->create();
        $reported->forceFill(['suspended_at' => now()])->save();

        $this->service->report(User::factory()->create()->id, $reported->id, ReportReason::Underage);

        $this->assertNull($reported->fresh()->restricted_at);
        $this->assertNotNull($reported->fresh()->suspended_at);
    }
}
