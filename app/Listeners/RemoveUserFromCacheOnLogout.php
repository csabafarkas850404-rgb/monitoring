<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cache;

/**
 * Kijelentkezéskor törli a user cache-bejegyzését (auth_user:{id}) - lásd
 * CacheUserOnLogin. Az app/Listeners auto-discovery-vel regisztrálódik.
 */
class RemoveUserFromCacheOnLogout
{
    public function handle(Logout $event): void
    {
        if (! $event->user) {
            return;
        }

        $prefix = config('cache-auth-user.key_prefix', 'auth_user:');
        $store = config('cache-auth-user.store');

        $cacheKey = $prefix.$event->user->getAuthIdentifier();

        Cache::store($store)->forget($cacheKey);
    }
}
