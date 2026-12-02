<?php

namespace App\Services;

use App\Enums\SubscriptionPlan;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\CrossRegionCache;

/**
 * A userhez kötött ÖSSZES ismert cache-bejegyzés törlése, egy helyen
 * összefogva - lásd AdminUserController::clearCache() (admin "Cache
 * ürítése" gomb, /admin/users). Az egyes cache-kulcsokat szándékosan NEM
 * itt duplikáljuk újra: minden érintett osztály saját maga adja a public
 * forget*()-jét (User::nameCacheKey()/UserRegion::cacheKey() publikus),
 * hogy a kulcs formátuma egyetlen helyen legyen definiálva.
 */
class UserCacheClearingService
{
    public function __construct(
        private readonly UserNotificationService $userNotificationService,
    ) {}

    public function clear(User $user): void
    {
        // Mindkét régió Redisében (lásd App\Support\CrossRegionCache): a
        // felfüggesztés/auth-user/régió a másik régióban sem maradhat régi.
        CrossRegionCache::forget(config('cache-auth-user.key_prefix', 'auth_user:').$user->id, config('cache-auth-user.store'));
        // A jogi elfogadás kulcsát lásd App\Repositories\EloquentLegalAcceptanceRepository::
        // logAcceptance(): a legal-compliance modul a saját repository-interfészén
        // (App\Contracts\LegalAcceptanceRepository) nem tesz közzé külön
        // forget-metódust, de a kulcs a configból (a driver-implementációtól
        // függetlenül) összeépíthető.
        CrossRegionCache::forget([
            User::nameCacheKey($user->id),
            User::suspendedCacheKey($user->id),
            UserRegion::cacheKey($user->id),
            Profile::cacheKey($user->id),
            config('legal-compliance.cache_keys.user_acceptance').$user->id,
        ]);

        SubscriptionPlan::forgetCachedForUser($user->id);
        $this->userNotificationService->forgetUnreadCountCache($user->id);

        // Újra, utolsóként: a fenti két törlés a user Redis-régióját
        // (App\Support\RegionalRedis) a fent már eldobott, tehát frissen,
        // DB-ből olvasott UserRegion alapján választja - ez a régiót (vagy a
        // "nincs sor" eredményt) újra cache-elné.
        CrossRegionCache::forget(UserRegion::cacheKey($user->id));
    }
}
