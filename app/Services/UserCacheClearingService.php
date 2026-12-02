<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\CrossRegionCache;

/**
 * A userhez kötött ÖSSZES ismert cache-bejegyzés törlése, egy helyen
 * összefogva - lásd AdminUserController::clearCache() (admin "Cache
 * ürítése" gomb, /admin/users). Az egyes cache-kulcsokat szándékosan NEM
 * itt duplikáljuk újra: minden érintett osztály saját maga adja a public
 * forget*()-jét (User::nameCacheKey()/UserRegion::cacheKey() már eddig is
 * publikus volt, a service-osztályokhoz - QrService, EventInviteQuotaService,
 * MatchesService, ChatService - ehhez a feature-höz vettünk fel egy-egy új
 * forget*ForUser() metódust), hogy a kulcs formátuma egyetlen helyen legyen
 * definiálva.
 *
 * Szándékosan KIMARAD:
 * - A QR-token cache (lásd QrService::qrTokenCacheKey()): a tokent
 *   azonosítja, nem a userId-t, egy adott user aktív tokenjei emiatt nem is
 *   kereshetők vissza a cache-ből.
 * - A napi/havi QR-meghívó és esemény-meghívó számlálók MÁR LEJÁRT (előző
 *   nap/hónap) kulcsai: ezek maguktól lejárnak, a jelenlegi naphoz/hónaphoz
 *   tartozót töröljük csak (lásd QrService::forgetAllCachedDataForUser()/
 *   EventInviteQuotaService::forgetAllCachedDataForUser()).
 */
class UserCacheClearingService
{
    public function __construct(
        private readonly QrService $qrService,
        private readonly EventInviteQuotaService $eventInviteQuotaService,
        private readonly MatchesService $matchesService,
        private readonly ChatService $chatService,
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

        $this->qrService->forgetAllCachedDataForUser($user);
        $this->eventInviteQuotaService->forgetAllCachedDataForUser($user);
        $this->matchesService->forgetCachedDataForUser($user);
        $this->chatService->forgetUnreadCountCache($user->id);
        $this->userNotificationService->forgetUnreadCountCache($user->id);

        // Újra, utolsóként: a fenti két törlés a user Redis-régióját
        // (App\Support\RegionalRedis) a fent már eldobott, tehát frissen,
        // DB-ből olvasott UserRegion alapján választja - ez a régiót (vagy a
        // "nincs sor" eredményt) újra cache-elné.
        CrossRegionCache::forget(UserRegion::cacheKey($user->id));
    }
}
