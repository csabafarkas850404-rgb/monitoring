<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;

/**
 * Atomi (versenyhelyzet-mentes) számláló-növelés lejárattal - használja
 * App\Services\QrService, LikeQuotaService, EventInviteQuotaService (napi/havi
 * meghívás- és lájk-kvóták).
 *
 * Redisen a növelés egyetlen kör: az INCRBY atomi, és a nem létező kulcsot
 * 1-re hozza létre, lejárat nélkül. A lejáratot csak az a hívó állítja be,
 * amelyik az 1-et kapta vissza (EXPIREAT), vagyis időszakonként egyszer megy
 * egy második kör. A korábbi Cache::add() + increment() páros minden
 * növelésnél két kör volt. Ha a folyamat az INCRBY és az EXPIREAT között
 * megszakad, a kulcs lejárat nélkül marad: ez nem torzít keretet, mert
 * minden számláló-kulcs tartalmazza az időszakát (nap vagy hónap), a
 * következő időszak új kulcsot használ.
 *
 * Más (nem Redis) tárolón marad az add() + increment(): ott az add() adja az
 * atomi "csak ha még nincs" létrehozást a lejárattal.
 *
 * Az increment() a memón (Cache::memo()) keresztül megy, hogy egy
 * ugyanebben a kérésben korábban memóriába olvasott számláló-érték ne
 * maradjon elavult (lásd QrService::getPlanForUser() docblockja). Az add()
 * szándékosan NEM: a MemoizedStore-nak nincs saját add()-ja, a Repository
 * ott nem atomi get()+put()-ra esne vissza.
 */
class AtomicCounter
{
    /**
     * Több számláló egyszerre: KEYS[i] = a számláló kulcsa, ARGV[i] = a lejárat
     * UNIX-időbélyege (EXPIREAT). Minden kulcs nő, és az 1-et kapó kap lejáratot.
     * Visszatérés: a növelt értékek, a KEYS sorrendjében.
     */
    private const string INCREMENT_MANY_SCRIPT = <<<'LUA'
        local values = {}
        for i, key in ipairs(KEYS) do
            local value = redis.call('INCR', key)
            if value == 1 then
                redis.call('EXPIREAT', key, ARGV[i])
            end
            values[i] = value
        end
        return values
        LUA;

    public static function increment(string $cacheKey, DateTimeInterface $expiresAt): int
    {
        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            Cache::add($cacheKey, 0, $expiresAt);

            return (int) Cache::memo()->increment($cacheKey);
        }

        $value = (int) Cache::memo()->increment($cacheKey);

        if ($value === 1) {
            $store->connection()->expireat($store->getPrefix().$cacheKey, $expiresAt->getTimestamp());
        }

        return $value;
    }

    /**
     * Több számláló növelése EGYETLEN Redis-körben (Lua-script), pl. egy
     * óránkénti és egy napi számláló egy műveletben. A többkulcsos script
     * cluster módban azonos hash-slotot kér: a hívó a kulcsokba egyező
     * {hash-tag}-et tegyen. Más (nem Redis) tárolón kulcsonként az increment().
     *
     * @param  array<string, DateTimeInterface>  $expirations  kulcs => lejárat
     * @return array<string, int> kulcs => a növelt érték
     */
    public static function incrementMany(array $expirations): array
    {
        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            $values = [];

            foreach ($expirations as $key => $expiresAt) {
                $values[$key] = self::increment($key, $expiresAt);
            }

            return $values;
        }

        $prefix = $store->getPrefix();
        $keys = array_keys($expirations);
        $values = $store->connection()->eval(
            self::INCREMENT_MANY_SCRIPT,
            count($keys),
            ...array_map(fn (string $key): string => $prefix.$key, $keys),
            ...array_map(fn (DateTimeInterface $expiresAt): int => $expiresAt->getTimestamp(), array_values($expirations)),
        );

        return array_combine($keys, array_map('intval', (array) $values));
    }
}
