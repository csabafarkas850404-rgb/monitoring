<?php

namespace App\Support;

use App\Http\Middleware\EnsureLegalCompliance;
use App\Http\Middleware\EnsureRegionSwitchCooldown;
use App\Models\Profile;
use App\Models\UserRegion;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;

/**
 * A bejelentkezett user cache-elt betöltése (auth_user:{id} kulcs, TTL és
 * store a config/cache-auth-user.php-ból; a bejegyzést a CacheUserOnLogin /
 * RemoveUserFromCacheOnLogout listener írja/törli), a Cache::memo()-n át
 * olvasva/írva. A user (auth_user:{id}) betöltésekor ugyanabba az egyetlen Redis MGET-be teszi a
 * profil- (profile:{id}) és - ha az APP_REGION be van állítva - a régió-
 * bejegyzést (user_region:{id}) is, amit a navbar-avatar (a profil) és az
 * EnsureRegionSwitchCooldown a kérés későbbi részében úgyis olvasni fog.
 * Az eredmény a Cache::memo()-ba kerül, ahonnan az olvasók már Redis-hívás nélkül olvasnak - kérésenként így 1 (vagy 2)
 * Redis round-trip marad a 2 (vagy 3) helyett.
 *
 * Csak akkor olvas előre egy kulcsot, ha az adott middleware (a profilnál az
 * EnsureLegalCompliance, vagyis a teljes oldalas, navbaros útvonalak) az aktuális
 * route-on tényleg lefut (a háttér poll-/heartbeat-végpontokról a
 * routes/web.php $pollingEndpointExclusions kiveszi őket) - különben a
 * leggyakoribb kérések kapnának felesleges, nagyobb MGET-választ. Route
 * nélkül (konzol, 404, JWT/API) a viselkedés a csomagéval azonos.
 *
 * A cache-írások és -törlések (User::booted(), UserCacheClearingService)
 * mind a Cache::memo()-n mennek át, így a memo nem tud elavulni.
 */
class PrefetchingUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier): ?Authenticatable
    {
        $prefix = config('cache-auth-user.key_prefix', 'auth_user:');
        $ttl = config('cache-auth-user.ttl', 86400);
        $store = config('cache-auth-user.store');

        $cacheKey = $prefix.$identifier;

        // Az előreolvasott kulcsok az alapértelmezett store memójába kerülnek
        // (Profile/UserRegion::cachedMany() is onnan olvas), ezért csak akkor
        // vonhatók össze, ha a user-cache is az alapértelmezett store-t
        // használja.
        $cacheKeys = $store === null && is_numeric($identifier)
            ? [$cacheKey, ...$this->middlewareCacheKeys((int) $identifier)]
            : [$cacheKey];

        $cachedData = Cache::memo($store)->many($cacheKeys)[$cacheKey];

        if ($cachedData && is_array($cachedData)) {
            $model = $this->createModel();
            $model->setRawAttributes($cachedData, true);
            $model->exists = true;

            return $model;
        }

        $user = parent::retrieveById($identifier);

        if ($user) {
            Cache::memo($store)->put($cacheKey, $user->getAttributes(), $ttl);
        }

        return $user;
    }

    /**
     * Azon middleware-ek cache-kulcsai, amik az aktuális route-on lefutnak
     * és ugyanezt a usert olvassák.
     *
     * @return array<int, string>
     */
    private function middlewareCacheKeys(int $userId): array
    {
        $route = request()->route();

        if (! $route instanceof Route) {
            return [];
        }

        $middleware = app('router')->gatherRouteMiddleware($route);
        $cacheKeys = [];

        if (in_array(EnsureLegalCompliance::class, $middleware, true)) {
            $cacheKeys[] = Profile::cacheKey($userId);
        }

        if (config('region-guard.region') && in_array(EnsureRegionSwitchCooldown::class, $middleware, true)) {
            $cacheKeys[] = UserRegion::cacheKey($userId);
        }

        return $cacheKeys;
    }
}
