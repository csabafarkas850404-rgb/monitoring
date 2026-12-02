<?php

namespace App\Support;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;

/**
 * Több cache-kulcs törlése a memón át (lásd Cache::memo() - a memós
 * olvasás miatt minden írásnak is azon kell átmennie, különben a kérés
 * további része a régi értéket látná), Redis cache-store mellett egyetlen
 * Redis-körben. A páros műveletek (match létrejötte/megszűnése, letiltás)
 * mindkét fél listáját egyszerre dobják el; kulcsonként külön DEL volt.
 *
 * A Redis-kliens pipeline-módba kerül (a Laravel PhpRedisConnection::
 * pipeline() callback nélkül magát a klienst adja vissza ebben a módban),
 * így a memón át futó DEL-ek csak sorba állnak, és az exec() egyszerre
 * küldi el őket. A pipeline alatt ezen a kapcsolaton más parancs nem fut.
 * Más store-nál (tesztek: array) kulcsonként töröl.
 */
final class BatchedCacheForget
{
    public static function keys(string ...$keys): void
    {
        $keys = array_values(array_unique($keys));
        $store = Cache::getStore();

        if (count($keys) < 2 || ! $store instanceof RedisStore) {
            foreach ($keys as $key) {
                Cache::memo()->forget($key);
            }

            return;
        }

        $connection = $store->connection();
        $connection->pipeline();

        try {
            foreach ($keys as $key) {
                Cache::memo()->forget($key);
            }
        } finally {
            $connection->exec();
        }
    }
}
