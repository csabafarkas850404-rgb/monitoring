<?php

namespace Tests\Feature\Api;

use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\LikeQuotaService;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * POST /api/v1/matches/{user} (lájk), /unmatch, /mark-seen és GET
 * /api/v1/matches (kurzoros lista): a webes MatchController megfelelői, közös
 * DiscoverLikeService / MatchesService mögött.
 */
class MatchControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        foreach (User::pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function usersNearEachOther(): array
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($otherUser, 47.5000, 19.0450);

        return [$user, $otherUser];
    }

    public function test_the_first_like_is_recorded_and_the_reciprocal_like_creates_the_match(): void
    {
        [$user, $other] = $this->usersNearEachOther();

        $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.matched', false)
            ->assertJsonPath('data.like_quota.limit', 50)
            ->assertJsonPath('data.like_quota.used', 1)
            ->assertJsonPath('data.like_quota.remaining', 49);
        $this->assertTrue(DynamoUserLike::exists($user->id, $other->id));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $other->id]));

        $this->postJson("/api/v1/matches/{$user->id}", [], $this->bearer($other))
            ->assertOk()
            ->assertJsonPath('data.matched', true);
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $other->id]));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $other->id, 'matched_user_id' => $user->id]));
    }

    public function test_a_repeated_like_does_not_consume_the_quota_again(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        $headers = $this->bearer($user);

        $this->postJson("/api/v1/matches/{$other->id}", [], $headers)->assertOk();
        $this->postJson("/api/v1/matches/{$other->id}", [], $headers)->assertOk()->assertJsonPath('data.like_quota.used', 1);
    }

    public function test_an_exhausted_quota_gives_a_code_without_any_link(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        $quota = app(LikeQuotaService::class);

        for ($used = 0; $used < 50; $used++) {
            $quota->consume($user);
        }

        $response = $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))
            ->assertForbidden()
            ->assertJsonPath('error', 'like_quota_exceeded')
            ->assertJsonPath('message', __('matches.monthly_limit_reached', ['limit' => 50]))
            ->assertJsonPath('like_quota.limit', 50)
            ->assertJsonPath('like_quota.used', 50)
            ->assertJsonPath('like_quota.remaining', 0);

        $this->assertSame(['message', 'error', 'like_quota'], array_keys($response->json()));
        $this->assertFalse(DynamoUserLike::exists($user->id, $other->id));
        $this->assertSame(50, $quota->used($user));
    }

    public function test_the_quota_of_a_platinum_user_is_unlimited(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        config(['services.stripe.plans.platinum' => 'price_platinum_test']);
        $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_test_'.$user->id, 'stripe_status' => 'active', 'stripe_price' => 'price_platinum_test', 'quantity' => 1]);

        $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.like_quota.limit', null)
            ->assertJsonPath('data.like_quota.remaining', null);
    }

    public function test_a_user_outside_the_discover_area_is_refused_without_details(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($stranger, 40.4168, -3.7038);

        $this->postJson("/api/v1/matches/{$stranger->id}", [], $this->bearer($user))
            ->assertForbidden()
            ->assertExactJson(['message' => __('matches.cannot_match_user'), 'error' => 'match_not_allowed']);
        $this->assertFalse(DynamoUserLike::exists($user->id, $stranger->id));
    }

    public function test_a_blocked_or_restricted_user_cannot_be_liked(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        app(UserSafetyService::class)->block($other->id, $user->id);

        $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'match_not_allowed');
        $this->assertSame(0, app(LikeQuotaService::class)->used($user));
    }

    public function test_an_unknown_user_is_a_404_and_liking_yourself_is_a_422(): void
    {
        [$user] = $this->usersNearEachOther();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/matches/999999999', [], $headers)->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->postJson("/api/v1/matches/{$user->id}", [], $headers)->assertUnprocessable()->assertJsonPath('error', 'cannot_match_self');
    }

    public function test_an_already_matched_user_gives_409(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        app(MatchesService::class)->createMatch($user->id, $other->id);

        $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))->assertStatus(409)->assertJsonPath('error', 'already_matched');
    }

    public function test_a_non_numeric_user_id_does_not_match_the_route(): void
    {
        [$user] = $this->usersNearEachOther();

        $this->postJson('/api/v1/matches/abc', [], $this->bearer($user))->assertNotFound();
    }

    public function test_the_match_list_is_paged_with_a_cursor_in_the_web_order(): void
    {
        $user = User::factory()->create();
        $partners = User::factory()->count(5)->create();

        foreach ($partners as $partner) {
            app(MatchesService::class)->createMatch($user->id, $partner->id);
        }

        $headers = $this->bearer($user);
        $full = $this->getJson('/api/v1/matches?limit=50', $headers)->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('meta.next_cursor', null);
        $this->assertSame(app(MatchesService::class)->getMatchesForUserWithDetails($user->id)->pluck('user_id')->all(), array_column($full->json('data'), 'user_id'));

        $first = $this->getJson('/api/v1/matches?limit=2', $headers)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.per_page', 2);
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $second = $this->getJson('/api/v1/matches?limit=2&cursor='.$cursor, $headers)->assertOk()->assertJsonCount(2, 'data');
        $third = $this->getJson('/api/v1/matches?limit=2&cursor='.$second->json('meta.next_cursor'), $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.next_cursor', null);

        $paged = array_merge(array_column($first->json('data'), 'user_id'), array_column($second->json('data'), 'user_id'), array_column($third->json('data'), 'user_id'));
        $this->assertSame(array_column($full->json('data'), 'user_id'), $paged);
    }

    public function test_a_match_item_has_the_documented_shape(): void
    {
        $user = User::factory()->create();
        $partner = User::factory()->create(['name' => 'Partner']);
        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->getJson('/api/v1/matches', $this->bearer($user))
            ->assertOk()
            ->assertJsonStructure(['data' => [['user_id', 'name', 'avatar_url', 'match_id', 'matched_at', 'has_conversation', 'last_message', 'same_region']], 'meta' => ['per_page', 'next_cursor']])
            ->assertJsonPath('data.0.user_id', $partner->id)
            ->assertJsonPath('data.0.name', 'Partner')
            ->assertJsonPath('data.0.has_conversation', false)
            ->assertJsonPath('data.0.last_message', null);
    }

    public function test_the_list_validates_the_cursor_and_the_limit(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->getJson('/api/v1/matches?cursor=not-a-cursor', $headers)->assertUnprocessable()->assertJsonValidationErrors(['cursor']);
        $this->getJson('/api/v1/matches?limit=0', $headers)->assertUnprocessable()->assertJsonValidationErrors(['limit']);
        $this->getJson('/api/v1/matches?limit=51', $headers)->assertUnprocessable()->assertJsonValidationErrors(['limit']);
    }

    public function test_a_suspended_partner_is_left_out_of_the_page(): void
    {
        $user = User::factory()->create();
        $partner = User::factory()->create();
        $suspended = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $partner->id);
        app(MatchesService::class)->createMatch($user->id, $suspended->id);
        $suspended->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/v1/matches', $this->bearer($user))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $partner->id);
    }

    public function test_unmatch_removes_the_match_both_ways_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $partner = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $partner->id);
        $headers = $this->bearer($user);

        $this->postJson("/api/v1/matches/{$partner->id}/unmatch", [], $headers)->assertNoContent();
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $partner->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $partner->id, 'matched_user_id' => $user->id]));
        $this->assertDatabaseMissing('user_blocks', ['blocker_id' => $user->id]);

        $this->postJson("/api/v1/matches/{$partner->id}/unmatch", [], $headers)->assertNoContent();
    }

    public function test_mark_seen_consumes_the_new_match_notifications(): void
    {
        [$user, $other] = $this->usersNearEachOther();
        $this->postJson("/api/v1/matches/{$other->id}", [], $this->bearer($user))->assertOk();
        $this->postJson("/api/v1/matches/{$user->id}", [], $this->bearer($other))->assertOk()->assertJsonPath('data.matched', true);

        $this->postJson('/api/v1/matches/mark-seen', [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.new_match_user_ids', [$other->id])
            ->assertJsonPath('data.unread_count', 0);

        $this->postJson('/api/v1/matches/mark-seen', [], $this->bearer($user))->assertOk()->assertJsonPath('data.new_match_user_ids', []);
    }

    public function test_all_endpoints_need_a_token_and_a_finished_profile(): void
    {
        $this->getJson('/api/v1/matches')->assertUnauthorized();
        $this->postJson('/api/v1/matches/1')->assertUnauthorized();
        $this->postJson('/api/v1/matches/1/unmatch')->assertUnauthorized();
        $this->postJson('/api/v1/matches/mark-seen')->assertUnauthorized();

        $withoutProfile = User::factory()->withoutProfile()->create();
        $headers = $this->bearer($withoutProfile);
        $this->getJson('/api/v1/matches', $headers)->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
        $this->postJson('/api/v1/matches/1', [], $headers)->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
    }

    public function test_likes_are_throttled_like_the_web_route(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/matches/999999999', [], $headers)->assertNotFound();
        }

        $this->postJson('/api/v1/matches/999999999', [], $headers)->assertTooManyRequests();
    }
}
