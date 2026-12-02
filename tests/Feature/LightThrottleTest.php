<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A throttle.light Redis cache-store mellett (élesben) egyetlen
 * Lua-scripttel számol - lásd App\Http\Middleware\LightThrottle.
 * A tesztek alapból array cache-t használnak (ott a RateLimiter-ág fut, amit
 * a ThrottleBucketsTest fed le), ezért itt kifejezetten a teszteknek
 * fenntartott Redis cache-adatbázisra (phpunit.xml REDIS_CACHE_DB) váltunk.
 */
class LightThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Cache::store('redis')->flush();

        parent::tearDown();
    }

    public function test_the_heartbeat_returns_429_after_its_limit_with_the_redis_cache_store(): void
    {
        config(['cache.default' => 'redis']);

        for ($heartbeat = 0; $heartbeat < 6; $heartbeat++) {
            $this->getJson('/csrf-heartbeat')->assertOk();
        }

        $this->getJson('/csrf-heartbeat')->assertTooManyRequests();
    }

    public function test_the_redis_throttled_response_carries_the_remaining_seconds(): void
    {
        config(['cache.default' => 'redis']);
        for ($heartbeat = 0; $heartbeat < 6; $heartbeat++) {
            $this->getJson('/csrf-heartbeat')->assertOk();
        }

        $retryAfter = (int) $this->getJson('/csrf-heartbeat')->assertTooManyRequests()->headers->get('Retry-After');

        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);
    }

    public function test_the_redis_counter_window_expires_after_the_decay_time(): void
    {
        config(['cache.default' => 'redis']);
        for ($heartbeat = 0; $heartbeat < 6; $heartbeat++) {
            $this->getJson('/csrf-heartbeat')->assertOk();
        }

        $counterKeys = Cache::store('redis')->getStore()->connection()->keys('*throttle:csrf:*');

        $this->assertCount(1, $counterKeys);
        // Tömör kulcs: vendégnél "csrf:ip{ip}", nem sha1-hash.
        $this->assertMatchesRegularExpression('/throttle:csrf:ip[0-9a-f.:]+$/', $counterKeys[0]);
        $ttl = Cache::store('redis')->getStore()->connection()->client()->ttl(
            str_replace(config('database.redis.options.prefix'), '', $counterKeys[0])
        );
        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(60, $ttl);
    }

    public function test_the_redis_counter_key_of_a_logged_in_user_is_compact_and_cannot_collide_with_an_ip(): void
    {
        config(['cache.default' => 'redis']);
        Route::middleware(['web', 'throttle.light:3,1,probe'])->get('/_throttle-probe', fn () => 'ok');
        $user = User::factory()->create();

        $this->actingAs($user)->get('/_throttle-probe')->assertOk();

        $counterKeys = Cache::store('redis')->getStore()->connection()->keys('*throttle:probe:*');

        $this->assertCount(1, $counterKeys);
        $this->assertStringEndsWith('throttle:probe:u'.$user->id, $counterKeys[0]);
    }
}
