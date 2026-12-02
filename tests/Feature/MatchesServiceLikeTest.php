<?php

namespace Tests\Feature;

use App\Enums\LikeOutcome;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\LikeQuotaService;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * A Felfedezés lájk-alapú match-folyamata: App\Services\MatchesService::
 * likeUser() és App\Models\DynamoUserLike.
 */
class MatchesServiceLikeTest extends TestCase
{
    use RefreshDatabase;

    private MatchesService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(MatchesService::class);
    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        foreach (User::withTrashed()->pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function matchExists(User $a, User $b): bool
    {
        return DynamoUserMatch::find(['user_id' => $a->id, 'matched_user_id' => $b->id]) !== null
            && DynamoUserMatch::find(['user_id' => $b->id, 'matched_user_id' => $a->id]) !== null;
    }

    private function monthlyCount(User $user): int
    {
        return app(LikeQuotaService::class)->used($user);
    }

    public function test_a_first_like_is_recorded_without_creating_a_match(): void
    {
        [$a, $b] = User::factory()->count(2)->create();

        $this->assertSame(LikeOutcome::Liked, $this->service->likeUser($a, $b->id));

        $this->assertTrue(DynamoUserLike::exists($a->id, $b->id));
        $this->assertFalse($this->matchExists($a, $b));
    }

    public function test_a_reciprocal_like_creates_the_match(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $this->service->likeUser($a, $b->id);

        $this->assertSame(LikeOutcome::Matched, $this->service->likeUser($b, $a->id));

        $this->assertTrue($this->matchExists($a, $b));
    }

    public function test_only_the_first_liker_is_notified_of_the_match(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $notifications = app(UserNotificationService::class);

        $this->service->likeUser($a, $b->id);
        $this->assertCount(0, $notifications->getForUser($a->id));
        $this->assertCount(0, $notifications->getForUser($b->id));

        $this->service->likeUser($b, $a->id);

        $this->assertCount(1, $notifications->getForUser($a->id));
        $this->assertCount(0, $notifications->getForUser($b->id));
    }

    public function test_an_already_recorded_like_does_not_consume_the_monthly_quota_again(): void
    {
        [$a, $b] = User::factory()->count(2)->create();

        $this->service->likeUser($a, $b->id);
        $this->service->likeUser($a, $b->id);

        $this->assertSame(1, $this->monthlyCount($a));
    }

    public function test_the_monthly_quota_counts_likes(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create();
        Cache::put("matches_count:{$a->id}:".now()->format('Y-m'), 49, now()->endOfMonth());

        $this->service->likeUser($a, $b->id);

        $this->expectException(MonthlyLikeLimitReachedException::class);
        $this->service->likeUser($a, $c->id);
    }

    public function test_a_limit_rejected_like_is_not_recorded(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        Cache::put("matches_count:{$a->id}:".now()->format('Y-m'), 50, now()->endOfMonth());

        try {
            $this->service->likeUser($a, $b->id);
            $this->fail('A havi keret túllépése nem dobott kivételt.');
        } catch (MonthlyLikeLimitReachedException) {
            $this->assertFalse(DynamoUserLike::exists($a->id, $b->id));
        }
    }

    public function test_liking_an_already_matched_user_is_rejected_without_recording_a_like(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $this->service->createMatch($a->id, $b->id);

        try {
            $this->service->likeUser($a, $b->id);
            $this->fail('Az ismételt lájk nem dobott kivételt.');
        } catch (MatchAlreadyExistsException) {
            $this->assertFalse(DynamoUserLike::exists($a->id, $b->id));
            $this->assertSame(0, $this->monthlyCount($a));
        }
    }

    /**
     * Egyidejű lájknál mindkét fél beírja a sajátját, és mindketten látják
     * a másikét: a második createMatch() MatchAlreadyExistsException-t kap,
     * ami nem hiba - a match létezik.
     */
    public function test_simultaneous_likes_end_in_one_match_for_both_sides(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        DynamoUserLike::record($a->id, $b->id);
        DynamoUserLike::record($b->id, $a->id);

        $this->assertSame(LikeOutcome::Matched, $this->service->likeUser($a, $b->id));

        // B kérése még azelőtt indult, hogy A kérése létrehozta a matchet:
        // az ő matchlista-cache-e (a védőháló) még régi.
        Cache::put(DynamoUserMatch::matchedUserIdsCacheKey($b->id), [], 600);

        $this->assertSame(LikeOutcome::Matched, $this->service->likeUser($b, $a->id));

        $this->assertTrue($this->matchExists($a, $b));
        $this->assertSame(1, DynamoUserMatch::where('user_id', $a->id)->count());
    }

    public function test_an_expired_like_is_ignored_and_can_be_recorded_again(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        DynamoUserLike::record($a->id, $b->id);

        $this->travel(config('likes.ttl_days') + 1)->days();

        $this->assertFalse(DynamoUserLike::exists($a->id, $b->id));
        $this->assertSame([], DynamoUserLike::likedUserIds($a->id));
        $this->assertTrue(DynamoUserLike::record($a->id, $b->id));
    }

    public function test_an_expired_reciprocal_like_does_not_create_a_match(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        DynamoUserLike::record($a->id, $b->id);

        $this->travel(config('likes.ttl_days') + 1)->days();

        $this->assertSame(LikeOutcome::Liked, $this->service->likeUser($b, $a->id));
        $this->assertFalse($this->matchExists($a, $b));
    }

    public function test_liked_user_ids_are_cached_and_refreshed_by_a_new_like(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create();

        $this->service->likeUser($a, $b->id);
        $this->assertSame([$b->id], $this->service->getLikedUserIds($a->id)->all());

        $this->service->likeUser($a, $c->id);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $this->service->getLikedUserIds($a->id)->all());
    }

    public function test_unmatching_removes_the_likes_so_a_new_like_does_not_rematch_instantly(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $this->service->likeUser($a, $b->id);
        $this->service->likeUser($b, $a->id);

        $this->service->unmatch($a->id, $b->id);

        $this->assertFalse(DynamoUserLike::exists($a->id, $b->id));
        $this->assertFalse(DynamoUserLike::exists($b->id, $a->id));
        $this->assertSame(LikeOutcome::Liked, $this->service->likeUser($a, $b->id));
        $this->assertFalse($this->matchExists($a, $b));
    }

    public function test_deleting_all_likes_of_a_user_leaves_the_likes_towards_them(): void
    {
        [$a, $b, $c] = User::factory()->count(3)->create();
        DynamoUserLike::record($a->id, $b->id);
        DynamoUserLike::record($a->id, $c->id);
        DynamoUserLike::record($b->id, $a->id);

        DynamoUserLike::deleteAllFrom($a->id);

        $this->assertFalse(DynamoUserLike::exists($a->id, $b->id));
        $this->assertFalse(DynamoUserLike::exists($a->id, $c->id));
        $this->assertTrue(DynamoUserLike::exists($b->id, $a->id));
    }
}
