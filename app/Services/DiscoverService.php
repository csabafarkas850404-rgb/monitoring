<?php

namespace App\Services;

use App\Enums\LookingFor;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kik jelenhetnek meg egy user Discoverében - ugyanezek a szabályok döntik
 * el azt is, kivel matchelhet a Discoverből (MatchController::store()):
 * korábban a match-végpont bármely user-ID-t elfogadott, így a Discover
 * szűrői (távolság, felfüggesztés, kölcsönös preferencia) egy közvetlen
 * kéréssel megkerülhetők voltak.
 *
 * A QR-meghívó (QrService::acceptQrCode()) szándékosan nem ezen megy át:
 * ott a két user személyesen találkozik.
 */
class DiscoverService
{
    public function __construct(
        private readonly MatchesService $matchesService,
        private readonly UserSafetyService $userSafetyService,
        private readonly UserLocationService $userLocationService,
    ) {}

    /**
     * Olyan userek, akikkel $userId MÉG nincs matchelve, akiket még nem
     * lájkolt (lásd MatchesService::likeUser()), és nem is blokkolta/
     * blokkolta le egyik fél a másikat - a lehetséges matchek.
     * Null, ha $userId-nek nincs tárolt koordinátája (lásd
     * DiscoverController::list() "location_required").
     *
     * A már matchelt userek kizárása a DynamoDB-ből jövő matched_user_id
     * listával, a blokkolt userek kizárása a UserSafetyService::
     * blockedUserIds()-szal történik - MINDKETTŐ egy-egy önálló lekérdezés,
     * amiket már PHP-ban vonunk ki a közeli userek listájából, így a fő SQL
     * lekérdezés csak egyetlen whereIn()-t kap (két NOT IN lista helyett), és
     * üres maradéknál le sem fut. Korábban a blokkolás-ellenőrzés
     * (UserSafetyService::isBlocked()) candidate-enként külön SQL-lekérdezést
     * indított (N+1). A users/profiles sorokból csak a válaszhoz kellő
     * oszlopokat kérjük le, a saját profil a cache-ből jön.
     *
     * A találatok két lépésben vannak korlátozva: a Postgres a sugáron belüli
     * legközelebbi `config('location.discover_nearby_limit')` usert adja
     * vissza (így a MySQL whereIn() mérete sűrű régióban sem nő korlátlanul),
     * ebből a MySQL szűrés után véletlenszerűen legfeljebb
     * `config('location.discover_max_candidates')` darab kerül a válaszba.
     *
     * @return Collection<int, User>|null
     */
    public function candidates(int $userId): ?Collection
    {
        // A user mentett szűrője (kor, távolság; lásd Profile::discoverFilter()) a
        // profil-cache-ből jön, külön olvasás nélkül. A távolság felső határa
        // sosem haladja meg a Felfedezés globális sugarát.
        $filter = (Profile::cachedByUserId($userId) ?? new Profile)->discoverFilter();

        $nearbyUserIds = $this->userLocationService->nearbyUserIds(
            $userId,
            $filter['distance_max'],
            config('location.discover_nearby_limit'),
            $filter['distance_min'],
        );

        if ($nearbyUserIds === null) {
            return null;
        }

        // A három kizáró lista (matchelt, lájkolt, letiltott userek) cache-e
        // egy Redis-körben (MGET) a memóba - a lenti olvasások a memóból
        // jönnek, csak a hiányzót tölti a saját forrása (korábban 3 GET).
        Cache::memo()->many([
            DynamoUserMatch::matchedUserIdsCacheKey($userId),
            DynamoUserLike::likedUserIdsCacheKey($userId),
            UserSafetyService::blockedUserIdsCacheKey($userId),
        ]);

        $candidateIds = collect($nearbyUserIds)
            ->diff($this->matchesService->getMatchedUserIds($userId))
            ->diff($this->matchesService->getLikedUserIds($userId))
            ->diff($this->userSafetyService->blockedUserIds($userId))
            ->reject(fn (int|string $id) => (int) $id === $userId)
            ->values();

        if ($candidateIds->isEmpty()) {
            return collect();
        }

        // Egyetlen lekérdezés: a profil-szűrés és az avatar-mezők a joinból
        // jönnek (a korábbi whereHas() + with('profile') két kör volt). A
        // profiles.user_id egyedi, a join nem duplikál.
        $candidates = $this->compatibleUsers($userId)
            ->select(['users.id', 'users.name', 'profiles.avatar_path', 'profiles.illustrated_avatar_key'])
            ->whereIn('users.id', $candidateIds)
            ->tap(fn (Builder $query) => $this->applyAgeFilter($query, $filter))
            ->inRandomOrder()
            ->limit(config('location.discover_max_candidates'))
            ->get();

        $this->rememberShownCandidates($userId, $candidates);

        return $candidates;
    }

    /**
     * A Felfedezés kártyái a válaszhoz (webes DiscoverController::list() és az
     * API közös adata): a candidates() jelöltjei id/név/avatar-URL formában.
     * Null, ha a usernek nincs tárolt koordinátája ("location_required").
     *
     * @return Collection<int, array{id: int, name: string, avatar_url: ?string}>|null
     */
    public function candidateCards(int $userId): ?Collection
    {
        return $this->candidates($userId)?->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => (new Profile)->setRawAttributes([
                'avatar_path' => $user->getAttribute('avatar_path'),
                'illustrated_avatar_key' => $user->getAttribute('illustrated_avatar_key'),
            ])->avatarUrl(),
        ]);
    }

    /**
     * A kor-szűrő a profiles.birthdate-re: a már legfeljebb néhány ezres
     * (PK-s whereIn) jelölthalmazon fut, ezért külön index nem kell. A
     * szélső értékek (18 és 99) "nincs korlát"-ot jelentenek, így a
     * születési dátum nélküli profilokat sem zárják ki.
     *
     * @param  Builder<User>  $query
     * @param  array{age_min: int, age_max: int}  $filter
     */
    private function applyAgeFilter(Builder $query, array $filter): void
    {
        if ($filter['age_min'] > Profile::FILTER_AGE_MIN) {
            $query->where('profiles.birthdate', '<=', now()->subYears($filter['age_min'])->toDateString());
        }

        if ($filter['age_max'] < Profile::FILTER_AGE_MAX) {
            $query->where('profiles.birthdate', '>', now()->subYears($filter['age_max'] + 1)->toDateString());
        }
    }

    /**
     * Megjelenhet-e $targetUserId a $userId Discoverében: nincs
     * felfüggesztve, kitöltött a profilja, kölcsönösen megfelelnek egymás
     * preferenciájának, és $userId Discover-körzetében van (ha $userId
     * kézi helyzetet használ - Platinum -, az ahhoz képest számít, lásd
     * UserLocationService::setManualLocation()). A már meglévő match, a
     * letiltás és a korlátozás kizárását a MatchesService::likeUser() végzi.
     *
     * Az olcsóbb MySQL-feltétel fut előbb, a Postgres-távolság csak utána - és
     * csak akkor, ha $targetUserId nem volt a $userId nemrég kiadott
     * Discover-listájában (lásd rememberShownCandidates()). A lájk mindig egy
     * megmutatott kártyáról jön, így a Postgres-kapcsolat (TLS + új szerver-
     * folyamat) lájkonként elmarad; a felfüggesztést és a preferenciát a MySQL
     * továbbra is frissen ellenőrzi.
     */
    public function isCandidate(int $userId, int $targetUserId): bool
    {
        return $this->likeEligibility($userId, $targetUserId) !== null;
    }

    /**
     * Az isCandidate() döntése a lájkhoz, a korlátozás-ellenőrzéssel együtt:
     * null, ha $targetUserId nem jelenhet meg a $userId Discoverében;
     * különben az, hogy a két user BÁRMELYIKE "pending review" korlátozás
     * alatt áll-e (lásd UserSafetyService::isAnyRestricted()).
     *
     * A kettő egyetlen friss MySQL-lekérdezés: a cél user sora a
     * restricted_at-tel, a lájkoló korlátozása egy elsődleges kulcsos
     * al-lekérdezésből. Korábban a lájk két külön lekérdezést futtatott (a
     * jelölt-ellenőrzést itt, a korlátozást a MatchesService-ben).
     */
    public function likeEligibility(int $userId, int $targetUserId): ?bool
    {
        $target = $this->compatibleUsers($userId)
            ->whereKey($targetUserId)
            ->select(['users.restricted_at'])
            ->selectSub(User::query()->whereKey($userId)->whereNotNull('restricted_at')->selectRaw('1'), 'liker_restricted')
            ->toBase()
            ->first();

        if ($target === null) {
            return null;
        }

        $anyRestricted = $target->restricted_at !== null || $target->liker_restricted !== null;

        // A memón át: a lájk elején a DiscoverLikeService egy MGET-ben
        // előreolvassa (a tiltás-, a match- és a csomag-cache-sel együtt).
        if (in_array($targetUserId, Cache::memo()->get(self::shownCandidatesKey($userId), []), true)) {
            return $anyRestricted;
        }

        $withinRadius = $this->userLocationService->isWithinRadius(
            $userId,
            $targetUserId,
            (float) config('location.discover_radius_km'),
        );

        return $withinRadius ? $anyRestricted : null;
    }

    /**
     * A $userId-nak most kiadott Discover-lista user-ID-i, rövid ideig - a
     * lájk ezekre már nem kérdezi le újra a Postgres-távolságot (lásd
     * isCandidate()). A lista legfeljebb config('location.discover_max_candidates')
     * elem; egy újabb lista lekérése felülírja. Az élettartam alatt a
     * jelölt elköltözhetett a körzetből - egy percekkel korábban megmutatott
     * kártya lájkja ettől még elfogadható.
     *
     * @param  Collection<int, User>  $candidates
     */
    private function rememberShownCandidates(int $userId, Collection $candidates): void
    {
        Cache::memo()->put(
            self::shownCandidatesKey($userId),
            $candidates->pluck('id')->map(fn (int|string $id) => (int) $id)->all(),
            now()->addMinutes((int) config('location.discover_shown_candidates_ttl_minutes')),
        );
    }

    public static function shownCandidatesKey(int $userId): string
    {
        return "discover_shown_candidates:{$userId}";
    }

    /**
     * A nem felfüggesztett, kitöltött profilú userek, akik kölcsönösen
     * megfelelnek $userId preferenciájának (App\Enums\LookingFor): csak
     * akkor szűkít valamelyik irányban, ha az adott félnek TÉNYLEGESEN be van
     * állítva a looking_for mezője - akinek nincs (pl. a mező bevezetése
     * előtt regisztrált userek), azt továbbra is mindenkinek mutatjuk, hogy
     * a bevezetés senkit ne zárjon ki hirtelen a felfedezésből.
     *
     * @return Builder<User>
     */
    private function compatibleUsers(int $userId): Builder
    {
        $myProfile = Profile::cachedByUserId($userId);
        $myGender = $myProfile?->gender;
        $myLookingFor = $myProfile?->looking_for;

        return User::query()
            ->join('profiles', 'profiles.user_id', '=', 'users.id')
            ->whereNull('users.suspended_at')
            ->whereNotNull('profiles.gender')
            ->when($myLookingFor !== null && $myLookingFor !== LookingFor::Both, fn ($query) => $query->where('profiles.gender', $myLookingFor->value))
            ->when($myGender !== null, fn ($query) => $query->where(function ($query) use ($myGender) {
                $query->whereNull('profiles.looking_for')
                    ->orWhere('profiles.looking_for', LookingFor::Both->value)
                    ->orWhere('profiles.looking_for', $myGender->value);
            }));
    }
}
