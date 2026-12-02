<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;

/**
 * Bejelentkezéskor a user nyers attribútumait a cache-be teszi
 * (auth_user:{id}) - ugyanezt a bejegyzést olvassa a session-beli user
 * feloldásakor az App\Support\PrefetchingUserProvider és a
 * User::findCached(). A kulcs-előtag, a TTL és a store a
 * config/cache-auth-user.php-ból jön.
 *
 * A bejegyzés törléséről lásd RemoveUserFromCacheOnLogout. A listener az
 * app/Listeners auto-discovery-vel (bootstrap/app.php withEvents()) a
 * handle() típusozott paraméteréből regisztrálódik.
 */
class CacheUserOnLogin
{
    public function handle(Login $event): void
    {
        if (! $event->user) {
            return;
        }

        $prefix = config('cache-auth-user.key_prefix', 'auth_user:');
        $ttl = config('cache-auth-user.ttl', 86400);
        $store = config('cache-auth-user.store');

        $cacheKey = $prefix.$event->user->getAuthIdentifier();

        // Egy frissen létrehozott (regisztráció, közösségi/telefonos belépés) modellen az
        // adatbázis-alapértékű és a nem megadott nullable oszlopok (pl. sessions_invalidated_at)
        // hiányoznak. Ha így kerülne a cache-be, a következő kérésen a PrefetchingUserProvider
        // hiányos modellt építene belőle (szigorú Eloquent alatt MissingAttributeException,
        // productionben az alapérték helyett null). Ezért az ilyen modellt egyszer újratöltjük.
        if (method_exists($event->user, 'refresh') && ! array_key_exists('sessions_invalidated_at', $event->user->getAttributes())) {
            $event->user->refresh();
        }

        // Csak a nyers attribútumokat mentjük tömbként
        Cache::store($store)->put($cacheKey, $event->user->getAttributes(), $ttl);
    }
}
