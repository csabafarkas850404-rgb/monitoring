<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Jobs\TriageUserReportJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserLocation;
use App\Models\UserReport;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());

        parent::tearDown();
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

    public function test_block_removes_an_existing_match_on_both_sides(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $matchId = app(MatchesService::class)->createMatch($userA->id, $userB->id)->first()->match_id;
        app(ChatService::class)->sendMessage($userB->id, $userA->id, 'Szia!');

        $this->service->block($userA->id, $userB->id);

        $this->assertNull(DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]));
        $this->assertCount(0, DynamoMessage::where('match_id', $matchId)->get());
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

    public function test_may_report_a_matched_user(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        app(MatchesService::class)->createMatch($reporter->id, $reported->id);

        $this->assertTrue($this->service->mayReport($reporter->id, $reported->id));
    }

    public function test_may_report_a_user_inside_the_discover_radius(): void
    {
        config(['location.discover_radius_km' => 100]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        // Budapest és Szeged ~160 km, Budapest és Kecskemét ~80 km.
        app(UserLocationService::class)->recordLocation($reporter, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($reported, 46.8964, 19.6897);

        $this->assertTrue($this->service->mayReport($reporter->id, $reported->id));
    }

    public function test_may_not_report_a_user_outside_the_discover_radius(): void
    {
        config(['location.discover_radius_km' => 100]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        app(UserLocationService::class)->recordLocation($reporter, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($reported, 46.2530, 20.1414);

        $this->assertFalse($this->service->mayReport($reporter->id, $reported->id));
    }

    public function test_may_not_report_a_nearby_user_whose_location_is_stale(): void
    {
        config(['location.discover_radius_km' => 100, 'location.discover_max_location_age_days' => 30]);
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        app(UserLocationService::class)->recordLocation($reporter, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($reported, 47.4980, 19.0403);
        UserLocation::whereKey($reported->id)->update(['updated_at' => now()->subDays(31)]);

        $this->assertFalse($this->service->mayReport($reporter->id, $reported->id));
    }

    public function test_may_not_report_an_unmatched_user_without_a_location(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $this->assertFalse($this->service->mayReport($reporter->id, $reported->id));
    }
}
