<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * A tesztek a fejlesztői Redis-szervert használják - lásd phpunit.xml: saját
 * adatbázis-index és "test:" előtagú pub/sub csatornák kellenek, különben a
 * dev kulcsait írnák/törölnék, és a dev booker-node megkapná az eseményeiket.
 */
class RedisTestIsolationTest extends TestCase
{
    public function test_tests_use_their_own_redis_databases(): void
    {
        $devAndDuskDatabases = ['0', '1', '2', '3'];

        $this->assertNotContains((string) config('database.redis.default.database'), $devAndDuskDatabases);
        $this->assertNotContains((string) config('database.redis.pubsub.database'), $devAndDuskDatabases);
        $this->assertNotContains((string) config('database.redis.cache.database'), $devAndDuskDatabases);
    }
}
