<?php

namespace Tests\Feature;

use App\Support\CrossRegionCache;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Exceptions;
use RedisException;
use Tests\TestCase;

/**
 * App\Support\CrossRegionCache: a helyi törlés mellett a többi régió
 * cache-Redisében is törli a kulcsot, és egy elérhetetlen régió nem dob
 * kivételt. A "másik régió" itt a teszt Redis egy másik adatbázisa
 * (a tényleges cache-kulcs-prefixszel), mert lokálban nincs két régió.
 */
class CrossRegionCacheTest extends TestCase
{
    private function replicaStore(string $connection): Repository
    {
        return Cache::build(['driver' => 'redis', 'connection' => $connection]);
    }

    private function configureReplica(string $name, string $database = '9'): void
    {
        Config::set("database.redis.{$name}", [
            ...config('database.redis.cache'),
            'database' => $database,
            'persistent_id' => $name,
        ]);
    }

    public function test_forget_removes_the_key_on_the_replica_too(): void
    {
        $this->configureReplica('region_eu_cache');
        Config::set('region-guard.cache_invalidation_replicate_to', ['region_eu_cache']);

        $replica = $this->replicaStore('region_eu_cache');
        $replica->put('cross-region-test-key', 'régi', 60);
        Cache::put('cross-region-test-key', 'helyi', 60);

        CrossRegionCache::forget('cross-region-test-key');

        $this->assertNull($replica->get('cross-region-test-key'));
        $this->assertNull(Cache::get('cross-region-test-key'));
    }

    public function test_forget_removes_several_keys_with_one_call(): void
    {
        $this->configureReplica('region_eu_cache');
        Config::set('region-guard.cache_invalidation_replicate_to', ['region_eu_cache']);

        $replica = $this->replicaStore('region_eu_cache');
        $replica->put('cross-region-a', 1, 60);
        $replica->put('cross-region-b', 2, 60);

        CrossRegionCache::forget(['cross-region-a', 'cross-region-b']);

        $this->assertNull($replica->get('cross-region-a'));
        $this->assertNull($replica->get('cross-region-b'));
    }

    public function test_an_unreachable_replica_does_not_throw_and_the_local_key_is_still_removed(): void
    {
        // A hibát a handler a hibanaplóba (reported_errors) írná, de ez a teszt nem fut
        // adatbázis-tranzakcióban: MySQL-en (CI) a sor a többi teszt elé maradna.
        Exceptions::fake();

        Config::set('database.redis.region_us_cache', [
            ...config('database.redis.cache'),
            'host' => '203.0.113.1',
            'port' => '1',
            'timeout' => 0.2,
            'read_timeout' => 0.2,
            'persistent_id' => 'region-us-cache-dead',
        ]);
        Config::set('region-guard.cache_invalidation_replicate_to', ['region_us_cache']);

        Cache::put('cross-region-local', 'x', 60);

        CrossRegionCache::forget('cross-region-local');

        $this->assertNull(Cache::get('cross-region-local'));
        Exceptions::assertReported(RedisException::class);
    }

    public function test_empty_config_only_forgets_locally(): void
    {
        Config::set('region-guard.cache_invalidation_replicate_to', []);

        Cache::put('cross-region-only-local', 'x', 60);

        CrossRegionCache::forget('cross-region-only-local');

        $this->assertNull(Cache::get('cross-region-only-local'));
    }
}
