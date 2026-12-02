<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessTokenBlacklist;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use RedisException;
use Tests\TestCase;

/**
 * A kijelentkezett access tokenek régiók közti kiírása (App\Services\
 * AccessTokenBlacklist, config('auth.jwt.blacklist.replicate_to')).
 */
class AccessTokenBlacklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_writes_the_token_to_the_other_regions_redis_with_the_remaining_lifetime(): void
    {
        $this->freezeTime();
        // Ugyanaz a szerver, mint a "default", de más DB index - lásd
        // UserNotificationServiceTest ugyanezt a mintát.
        Config::set('database.redis.region_us.host', config('database.redis.default.host'));
        Config::set('database.redis.region_us.database', 6);
        Config::set('auth.jwt.blacklist.replicate_to', ['region_us']);
        $issued = app(JwtService::class)->generate(User::factory()->create(), (string) Str::uuid());
        $this->travel(100)->seconds();
        $key = 'jwt:blacklist:'.$issued->claims->tokenId;

        try {
            app(AccessTokenBlacklist::class)->add($issued->claims);

            $this->assertSame(200, Redis::connection('region_us')->ttl($key));
            $this->assertTrue(app(AccessTokenBlacklist::class)->contains($issued->claims));
        } finally {
            Redis::connection('region_us')->del($key);
        }
    }

    public function test_an_unreachable_region_is_reported_without_failing_the_local_write(): void
    {
        Exceptions::fake();
        Config::set('database.redis.region_us.host', 'unreachable-region.invalid');
        Config::set('auth.jwt.blacklist.replicate_to', ['region_us']);
        $issued = app(JwtService::class)->generate(User::factory()->create(), (string) Str::uuid());

        app(AccessTokenBlacklist::class)->add($issued->claims);

        $this->assertTrue(app(AccessTokenBlacklist::class)->contains($issued->claims));
        Exceptions::assertReported(RedisException::class);
    }
}
