<?php

namespace App\Support;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cache-kulcsok törlése a saját ÉS a többi régió cache-Redisében.
 *
 * Több régiónál a Laravel cache régiónként külön Redisben él, egy
 * érvénytelenítés viszont csak a kiszolgáló régióét ürítené (pl. egy
 * felfüggesztés, a jogi régiók/dokumentumok, a GYIK a másik régióban a TTL
 * leteltéig a régi értéket adná). A helyi törlés a memón át megy (lásd
 * Cache::memo()), a többi régióba a config('region-guard.
 * cache_invalidation_replicate_to') szerinti, explicit felsorolt Redis
 * kapcsolatokon (config/database.php, pl. region_eu_cache) egyetlen DEL
 * megy - az App\Services\AccessTokenBlacklist mintájára. Egy elérhetetlen
 * régió nem akasztja meg a helyi műveletet: a hiba az error-reporterbe
 * kerül, és ott a kulcs legfeljebb a TTL-ig él.
 *
 * A távoli kulcs azonos a helyivel: a Cache::build() ugyanazt a
 * config('cache.prefix')-et és a kapcsolat Redis-prefixét használja.
 *
 * Nem érinti az App\Support\NodeLocalCache-t (konténerenkénti, ~30 mp-es
 * helyi réteg): azt távolról nem lehet üríteni, a TTL-en belül elavult
 * értéket adhat - ezeket a kulcsokat a hívó helyben külön NodeLocalCache::
 * forget()-tel dobja el.
 *
 * Single-region (üres lista) esetén csak a helyi törlés fut.
 */
final class CrossRegionCache
{
    /**
     * @param  string|list<string>  $keys
     * @param  ?string  $store  a helyi törlés store-ja (null = alapértelmezett)
     */
    public static function forget(string|array $keys, ?string $store = null): void
    {
        $keys = array_values(array_unique((array) $keys));

        foreach ($keys as $key) {
            Cache::memo($store)->forget($key);
        }

        self::forgetOnReplicas($keys);
    }

    /**
     * @param  list<string>  $keys
     */
    private static function forgetOnReplicas(array $keys): void
    {
        if ($keys === []) {
            return;
        }

        foreach (array_unique((array) config('region-guard.cache_invalidation_replicate_to', [])) as $connection) {
            try {
                $cacheStore = Cache::build(['driver' => 'redis', 'connection' => $connection])->getStore();

                if (! $cacheStore instanceof RedisStore) {
                    continue;
                }

                $prefix = $cacheStore->getPrefix();

                $cacheStore->connection()->del(...array_map(fn (string $key) => $prefix.$key, $keys));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
