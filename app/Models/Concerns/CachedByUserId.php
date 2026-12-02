<?php

namespace App\Models\Concerns;

use App\Support\BatchedCachePut;
use App\Support\CrossRegionCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Felhasználónként egy sorból álló modellek (App\Models\Profile,
 * App\Models\UserRegion) user_id szerinti cache-elése - a két modell
 * korábban szó szerint ugyanezt a cachedMany()-t, cacheKey()-t és
 * cache-törlő hookot tartalmazta, csak a kulcs-előtag és a lejárat tért el.
 *
 * Nyers attribútum-tömböt tárolunk (setRawAttributes()-szal hidratálva),
 * sosem cache-elt Eloquent-példányt - lásd App\Models\User::findCached()
 * docblockja, miért. A "nincs sor" eredményt is cache-eljük (false): egy
 * még sor nélküli user különben minden hívásnál SQL-lekérdezést futtatna;
 * a sor létrejöttekor/törlésekor a hook eldobja.
 *
 * Cache::memo(): ugyanazt a usert egy kérésen belül több hívó is kérdezi -
 * a második olvasás már memóriából jön. Az írás és a törlés is a memón megy
 * át, hogy a kérés további része ne lásson elavult értéket.
 *
 * FONTOS: a visszaadott példányokon SOSE hívj save()-et - kizárólag
 * olvasásra valók.
 */
trait CachedByUserId
{
    /** A cache-kulcs előtagja (pl. "profile:"). */
    abstract protected static function userCachePrefix(): string;

    /** A cache-bejegyzések lejárata másodpercben. */
    abstract protected static function userCacheTtl(): int;

    public static function bootCachedByUserId(): void
    {
        static::saved(fn (Model $model) => self::forgetCachedByUserId($model->user_id));
        static::deleted(fn (Model $model) => self::forgetCachedByUserId($model->user_id));
    }

    /**
     * Az osztály felülírhatja, ha a kulcsot a többi régió cache-ében is el
     * kell dobni (lásd App\Support\CrossRegionCache) - pl. a UserRegion.
     */
    protected static function replicatesCacheForgetToOtherRegions(): bool
    {
        return false;
    }

    private static function forgetCachedByUserId(int $userId): void
    {
        if (static::replicatesCacheForgetToOtherRegions()) {
            CrossRegionCache::forget(static::cacheKey($userId));

            return;
        }

        Cache::memo()->forget(static::cacheKey($userId));
    }

    public static function cacheKey(int $userId): string
    {
        return static::userCachePrefix().$userId;
    }

    /**
     * Több user sora egyszerre: egyetlen Cache::many() (Redis MGET), és a
     * cache-ből hiányzókra egyetlen whereIn().
     *
     * @param  iterable<int>  $userIds
     * @return Collection<int, ?static> user_id => modell (vagy null, ha nincs sora)
     */
    public static function cachedMany(iterable $userIds): Collection
    {
        $cacheKeys = collect($userIds)->unique()->mapWithKeys(fn (int $userId) => [$userId => static::cacheKey($userId)]);

        if ($cacheKeys->isEmpty()) {
            return collect();
        }

        $cached = Cache::memo()->many($cacheKeys->values()->all());
        $missingUserIds = $cacheKeys->filter(fn (string $cacheKey) => $cached[$cacheKey] === null)->keys();

        $loaded = $missingUserIds->isEmpty()
            ? collect()
            : static::whereIn('user_id', $missingUserIds)->get()->keyBy('user_id');

        if ($missingUserIds->isNotEmpty()) {
            BatchedCachePut::many(
                $missingUserIds->mapWithKeys(fn (int $userId) => [
                    static::cacheKey($userId) => $loaded->get($userId)?->getAttributes() ?? false,
                ])->all(),
                static::userCacheTtl(),
            );
        }

        return $cacheKeys->map(function (string $cacheKey, int $userId) use ($cached, $loaded) {
            if (is_array($cached[$cacheKey])) {
                $model = new static;
                $model->setRawAttributes($cached[$cacheKey], true);
                $model->exists = true;

                return $model;
            }

            return $loaded->get($userId);
        });
    }
}
