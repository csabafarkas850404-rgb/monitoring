<?php

namespace Tests\Feature;

use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\MatchesService;
use App\Services\PresenceService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

/**
 * A booker-node csak a "{prefix}watchable:{user_id}" SET-ben lévő userek
 * online-státuszát engedi figyelni (booker-node presenceService.
 * filterWatchable()) - ezt a SET-et a Laravel tartja karban: token-kiadáskor
 * újraírja, match létrejöttekor bővíti, unmatch/letiltáskor szűkíti, lásd
 * App\Services\PresenceService.
 */
class PresenceWatchableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.realtime_token_secret' => 'test-secret']);
    }

    protected function tearDown(): void
    {
        foreach (User::withTrashed()->pluck('id') as $userId) {
            $this->redis()->del($this->watchableKey($userId));
        }
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    public function test_issuing_a_realtime_token_stores_the_matched_partners_as_watchable(): void
    {
        [$user, $partnerA, $partnerB, $stranger] = User::factory()->count(4)->create();
        app(MatchesService::class)->createMatch($user->id, $partnerA->id);
        app(MatchesService::class)->createMatch($user->id, $partnerB->id);

        $this->actingAs($user)->getJson('/chat/realtime-token')->assertOk();

        $members = $this->redis()->smembers($this->watchableKey($user->id));
        sort($members);
        $this->assertSame([(string) $partnerA->id, (string) $partnerB->id], $members);
        $this->assertFalse((bool) $this->redis()->sismember($this->watchableKey($user->id), (string) $stranger->id));
        $ttl = $this->redis()->ttl($this->watchableKey($user->id));
        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(config('presence.watchable_ttl_seconds'), $ttl);
    }

    public function test_a_new_match_is_added_to_both_existing_watchable_sets(): void
    {
        [$user, $partner] = User::factory()->count(2)->create();
        app(PresenceService::class)->syncWatchable($user->id, [999]);
        app(PresenceService::class)->syncWatchable($partner->id, [998]);

        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->assertTrue((bool) $this->redis()->sismember($this->watchableKey($user->id), (string) $partner->id));
        $this->assertTrue((bool) $this->redis()->sismember($this->watchableKey($partner->id), (string) $user->id));
    }

    public function test_a_new_match_does_not_create_a_missing_watchable_set(): void
    {
        [$user, $partner] = User::factory()->count(2)->create();

        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->assertSame(0, (int) $this->redis()->exists($this->watchableKey($user->id)));
    }

    public function test_unmatch_removes_the_partners_from_each_others_watchable_set(): void
    {
        [$user, $partner] = User::factory()->count(2)->create();
        app(MatchesService::class)->createMatch($user->id, $partner->id);
        app(PresenceService::class)->syncWatchable($user->id, [$partner->id, 999]);
        app(PresenceService::class)->syncWatchable($partner->id, [$user->id]);

        app(MatchesService::class)->unmatch($user->id, $partner->id);

        $this->assertSame(['999'], $this->redis()->smembers($this->watchableKey($user->id)));
        $this->assertSame([], $this->redis()->smembers($this->watchableKey($partner->id)));
    }

    public function test_block_removes_the_blocker_from_the_blocked_users_watchable_set(): void
    {
        [$blocker, $blocked] = User::factory()->count(2)->create();
        app(MatchesService::class)->createMatch($blocker->id, $blocked->id);
        app(PresenceService::class)->syncWatchable($blocked->id, [$blocker->id]);

        app(UserSafetyService::class)->block($blocker->id, $blocked->id);

        $this->assertFalse((bool) $this->redis()->sismember($this->watchableKey($blocked->id), (string) $blocker->id));
    }

    /**
     * A booker-node a már élő feliratkozásokat erre az eseményre szünteti
     * meg (wsServer.revokeWatchBetween()) - a payload a két repó közti
     * szerződés része.
     */
    public function test_revoking_publishes_a_watch_revoked_event_for_the_booker_node(): void
    {
        $pipe = Mockery::mock();
        $pipe->shouldReceive('srem')->twice();
        $pipe->shouldReceive('publish')
            ->once()
            ->with(config('presence.events_channel'), json_encode(['type' => 'watch_revoked', 'user_ids' => [10, 20]]));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('pipeline')->once()->andReturnUsing(fn (callable $callback) => $callback($pipe));
        Redis::shouldReceive('connection')->with(config('presence.redis_connection'))->andReturn($connection);

        app(PresenceService::class)->revokeMutualWatch(10, 20);
    }

    private function watchableKey(int $userId): string
    {
        return config('presence.key_prefix').'watchable:'.$userId;
    }

    private function redis(): Connection
    {
        return Redis::connection(config('presence.redis_connection'));
    }
}
