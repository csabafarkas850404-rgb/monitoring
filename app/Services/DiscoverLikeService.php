<?php

namespace App\Services;

use App\Enums\LikeOutcome;
use App\Enums\SubscriptionPlan;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserNotCandidateException;
use App\Exceptions\UserRestrictedException;
use App\Models\DynamoUserMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Lájk a Felfedezésből - a webes MatchController::store() és az API
 * (Api\MatchController::store()) közös útja: előbb a "megjelenhet-e a célzott
 * user a lájkoló Felfedezésében" ellenőrzés, aztán a tényleges lájk.
 *
 * Csak olyan userrel lehet matchelni, aki a user Discoverében megjelenhet
 * (DiscoverService::isCandidate()): enélkül egy közvetlen kéréssel bárkivel
 * létrejöhetett volna a match, és ezzel a chat-hozzáférés is. A célzott user
 * csak az ID (nincs route model binding): az isCandidate() lekérdezése a
 * létezést is ellenőrzi, így egy nem létező ID-re nem jöhet létre "szellem"
 * match a DynamoDB-ben (ami a havi keretet is fogyasztaná). A létezést külön
 * csak az elutasító ágban kérdezzük le - a lájkonkénti users-olvasás így
 * elmarad.
 */
class DiscoverLikeService
{
    public function __construct(
        private readonly DiscoverService $discoverService,
        private readonly MatchesService $matchesService,
    ) {}

    /**
     * @throws ModelNotFoundException ha a célzott user nem létezik
     * @throws UserNotCandidateException ha nem jelenhet meg a Felfedezésben
     * @throws MonthlyLikeLimitReachedException
     * @throws MatchAlreadyExistsException
     * @throws InvalidArgumentException saját magára
     * @throws UserBlockedException
     * @throws UserRestrictedException
     */
    public function like(User $user, int $likedUserId): LikeOutcome
    {
        if ($user->id === $likedUserId) {
            return $this->matchesService->likeUser($user, $likedUserId);
        }

        // A lájk négy cache-olvasása (megmutatott jelöltek, tiltások, matchek,
        // csomag) egy Redis-körben (MGET) a memóba - a lenti olvasások onnan
        // jönnek, csak a hiányzót tölti a saját forrása (korábban 4 GET).
        Cache::memo()->many([
            DiscoverService::shownCandidatesKey($user->id),
            UserSafetyService::blockedUserIdsCacheKey($user->id),
            DynamoUserMatch::matchedUserIdsCacheKey($user->id),
            SubscriptionPlan::planCacheKey($user->id),
        ]);

        $anyRestricted = $this->discoverService->likeEligibility($user->id, $likedUserId);

        if ($anyRestricted === null) {
            if (! User::whereKey($likedUserId)->exists()) {
                throw (new ModelNotFoundException)->setModel(User::class, [$likedUserId]);
            }

            throw new UserNotCandidateException(__('matches.cannot_match_user'));
        }

        return $this->matchesService->likeUser($user, $likedUserId, $anyRestricted);
    }
}
