<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PresenceService;
use App\Support\RealtimeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * App\Services\PresenceService::heartbeat() a booker-node presence-
 * rendszerének (lásd config/presence.php, booker-node/docs/PRESENCE.md)
 * Redis-kulcsába ír - ez a teszt a TÉNYLEGES (docker) Redis-en keresztül,
 * a 'pubsub' kapcsolaton ellenőrzi, hogy a kulcs pontosan a booker-node
 * által is olvasott "presence:live:{user_id}" formátumban jön létre
 * (SEMMILYEN Laravel REDIS_PREFIX nélkül - lásd config/database.php
 * 'pubsub' kapcsolat docblockja) - ez a legfontosabb, könnyen csendben
 * elromló feltétel: egy rossz kapcsolat/prefix esetén a heartbeat lefutna
 * hiba nélkül, de a booker-node sosem látná.
 */
class PresenceControllerTest extends TestCase
{
    use RefreshDatabase;

    private function presenceKey(int $userId): string
    {
        return config('presence.key_prefix').'live:'.$userId;
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->post('/presence/heartbeat')->assertRedirect(route('login'));
    }

    public function test_heartbeat_writes_the_user_into_the_shared_presence_sorted_set(): void
    {
        $user = User::factory()->create();
        $redis = Redis::connection(config('presence.redis_connection'));
        $key = $this->presenceKey($user->id);
        $redis->del($key);

        $response = $this->actingAs($user)->post('/presence/heartbeat');

        $response->assertOk();
        $response->assertJson(['ok' => true]);

        $this->assertSame(1, $redis->zcard($key));
        $members = $redis->zrange($key, 0, -1);
        $this->assertSame(['laravel-heartbeat'], $members);

        $score = (float) $redis->zscore($key, 'laravel-heartbeat');
        $expectedExpiry = (microtime(true) * 1000) + config('presence.ttl_seconds') * 1000;
        // Nem várunk pontos egyezést (a hívás maga is telik időbe) - csak
        // hogy a score a jövőben van, kb. a configolt TTL-lel arányos
        // távolságra (±2 másodperc tolerancia).
        $this->assertEqualsWithDelta($expectedExpiry, $score, 2000);

        $redis->del($key);
    }

    public function test_repeated_heartbeats_refresh_the_same_member_instead_of_duplicating_it(): void
    {
        $user = User::factory()->create();
        $redis = Redis::connection(config('presence.redis_connection'));
        $key = $this->presenceKey($user->id);
        $redis->del($key);

        $this->actingAs($user)->post('/presence/heartbeat')->assertOk();
        $firstScore = (float) $redis->zscore($key, 'laravel-heartbeat');

        usleep(10000); // 10ms, hogy a második score biztosan később legyen

        $this->actingAs($user)->post('/presence/heartbeat')->assertOk();
        $secondScore = (float) $redis->zscore($key, 'laravel-heartbeat');

        $this->assertSame(1, $redis->zcard($key));
        $this->assertGreaterThan($firstScore, $secondScore);

        $redis->del($key);
    }

    /**
     * Lejárat nélkül egy soha vissza nem térő user kulcsa örökre a Redisben
     * maradna (a lejárt tagot csak egy későbbi heartbeat takarítaná ki).
     */
    public function test_heartbeat_gives_the_presence_key_an_expiry_of_the_configured_ttl(): void
    {
        config(['presence.ttl_seconds' => 180]);
        $user = User::factory()->create();
        $redis = Redis::connection(config('presence.redis_connection'));
        $key = $this->presenceKey($user->id);
        $redis->del($key);

        $this->actingAs($user)->post('/presence/heartbeat')->assertOk();

        $this->assertEqualsWithDelta(180000, $redis->pttl($key), 2000);

        $redis->del($key);
    }

    /**
     * A booker-node ugyanebbe a kulcsba írja a saját tagjait - ha azok
     * tovább érvényesek, a heartbeat nem vághatja le a kulcs lejáratát.
     */
    public function test_heartbeat_does_not_shorten_a_longer_expiry_set_by_another_writer(): void
    {
        config(['presence.ttl_seconds' => 180]);
        $user = User::factory()->create();
        $redis = Redis::connection(config('presence.redis_connection'));
        $key = $this->presenceKey($user->id);
        $redis->del($key);
        $redis->zadd($key, (microtime(true) * 1000) + 600000, 'node-instance');
        $redis->pexpire($key, 600000);

        $this->actingAs($user)->post('/presence/heartbeat')->assertOk();

        $this->assertGreaterThan(590000, $redis->pttl($key));
        $this->assertSame(2, $redis->zcard($key));

        $redis->del($key);
    }

    public function test_heartbeat_does_not_touch_other_users_presence_entries(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $redis = Redis::connection(config('presence.redis_connection'));
        $keyA = $this->presenceKey($userA->id);
        $keyB = $this->presenceKey($userB->id);
        $redis->del($keyA, $keyB);

        $this->actingAs($userA)->post('/presence/heartbeat')->assertOk();

        $this->assertSame(1, $redis->zcard($keyA));
        $this->assertSame(0, $redis->zcard($keyB));

        $redis->del($keyA, $keyB);
    }

    public function test_heartbeat_active_user_ids_report_the_http_clients_per_class(): void
    {
        [$webUser, $appUser, $bothUser, $nodeOnlyUser, $nobody] = User::factory()->count(5)->create()->all();
        $redis = Redis::connection(config('presence.redis_connection'));
        foreach ([$webUser, $appUser, $bothUser, $nodeOnlyUser, $nobody] as $user) {
            $redis->del($this->presenceKey($user->id));
        }
        $presence = app(PresenceService::class);
        $presence->heartbeat($webUser->id);
        $presence->heartbeat($appUser->id, RealtimeClient::App);
        $presence->heartbeat($bothUser->id);
        $presence->heartbeat($bothUser->id, RealtimeClient::App);
        // A booker-node saját tagja a push-döntésben nem számít.
        $redis->zadd($this->presenceKey($nodeOnlyUser->id), (int) round(microtime(true) * 1000) + 60000, 'node-instance-1');
        // Lejárt heartbeat sem számít.
        $redis->zadd($this->presenceKey($nobody->id), (int) round(microtime(true) * 1000) - 1000, 'laravel-heartbeat');

        $active = $presence->heartbeatActiveUserIds(
            [$webUser->id, $appUser->id, $bothUser->id, $nodeOnlyUser->id, $nobody->id],
            RealtimeClient::cases(),
        );

        $this->assertEqualsCanonicalizing([$webUser->id, $bothUser->id], $active['web']);
        $this->assertEqualsCanonicalizing([$appUser->id, $bothUser->id], $active['app']);
        $this->assertSame(['web' => [], 'app' => []], $presence->heartbeatActiveUserIds([], RealtimeClient::cases()));

        foreach ([$webUser, $appUser, $bothUser, $nodeOnlyUser, $nobody] as $user) {
            $redis->del($this->presenceKey($user->id));
        }
    }
}
