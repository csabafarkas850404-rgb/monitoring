<?php

namespace App\Support;

use DateInterval;
use DateTimeInterface;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;

/**
 * Több cache-kulcs írása a memón át (lásd Cache::memo()), Redis cache-store
 * mellett egyetlen Redis-körben - a read-through feltöltések (profil, régió,
 * név-cache) írása.
 *
 * A Cache::putMany() Redisen MULTI + kulcsonként SETEX + EXEC, és a phpredis
 * MULTI módban minden parancsot külön küld el: egy kulcs írása így három kör
 * volt, N kulcsé N + 2. Itt egy kulcs egy sima put() (egy SETEX), több kulcs
 * pedig pipeline-ban megy, ugyanazzal a fogással, mint a BatchedCacheForget:
 * a kliens pipeline-módjában a memón át futó put()-ok csak sorba állnak, az
 * exec() egyszerre küldi el őket. A pipeline alatt ezen a kapcsolaton más
 * parancs nem fut. Más store-nál (tesztek: array) marad a putMany().
 */
final class BatchedCachePut
{
    /**
     * @param  array<string, mixed>  $values
     */
    public static function many(array $values, DateTimeInterface|DateInterval|int $ttl): void
    {
        if ($values === []) {
            return;
        }

        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            Cache::memo()->putMany($values, $ttl);

            return;
        }

        if (count($values) === 1) {
            Cache::memo()->put(array_key_first($values), reset($values), $ttl);

            return;
        }

        $connection = $store->connection();
        $connection->pipeline();

        try {
            foreach ($values as $key => $value) {
                Cache::memo()->put($key, $value, $ttl);
            }
        } finally {
            $connection->exec();
        }
    }
}
