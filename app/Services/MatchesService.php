<?php

namespace App\Services;

use App\Enums\LikeOutcome;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserRestrictedException;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\BatchedCachePut;
use App\Support\DynamoDayBuckets;
use App\Support\DynamoDbPaginator;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

class MatchesService
{
    public function __construct(
        private readonly UserSafetyService $userSafetyService,
        private readonly UserNotificationService $notificationService,
        private readonly PresenceService $presenceService,
        private readonly LikeQuotaService $likeQuota,
    ) {}

    /**
     * Azonnali match két user között (QR-meghívó elfogadása) - ugyanabból a
     * havi keretből fogy egy egység, mint egy lájknál (lásd LikeQuotaService).
     *
     * Ha a tényleges createMatch() MatchAlreadyExistsException-t dob (pl. a
     * user kétszer scanneli be ugyanazt a QR-kódot), az egységet vissza kell
     * adni - különben a kereten olyan match is fogyasztana, ami valójában
     * soha nem jött létre.
     *
     * @throws MonthlyLikeLimitReachedException
     * @throws MatchAlreadyExistsException
     * @throws UserBlockedException
     * @throws UserRestrictedException
     */
    public function createMatchForUser(User $user, int $matchedUserId): Collection
    {
        $this->assertMayMatchWith($user, $matchedUserId);

        $this->likeQuota->consume($user);

        try {
            return $this->createMatch($user->id, $matchedUserId);
        } catch (MatchAlreadyExistsException $e) {
            $this->likeQuota->release($user);

            throw $e;
        }
    }

    /**
     * Lájk a Felfedezésből: a kártyára kattintás nem hoz létre azonnal
     * matchet. A lájk a DynamoDB "likes" táblába kerül (DynamoUserLike), a
     * match akkor jön létre, amikor a másik fél már korábban lájkolta a
     * usert - ezt a lájk beírása UTÁN, erősen konzisztens olvasással nézzük:
     * ha A és B egyszerre lájkol, mindkettő beírja a sajátját, és
     * legalább az egyik garantáltan látja a másikét (a második olvasó
     * mindig látja az elsőt). Ha mindketten látják, a createMatch()
     * attribute_not_exists feltétele dönti el, melyik hozza létre a matchet -
     * a vesztes MatchAlreadyExistsException-t kap, amit itt egyszerűen
     * "Matched"-ként kezelünk, mert a match ettől függetlenül létezik.
     *
     * A havi keret (LikeQuotaService) a leadott lájkokat számolja, nem a
     * létrejött matcheket: minden új lájk egy keretegység, egy már meglévő
     * lájk ismételt elküldése (dupla kattintás) viszont nem fogyaszt.
     *
     * A match értesítése csak az ELSŐ lájkolónak megy: a második, aki a
     * matchet "kattintással" létrehozta, azonnal látja az eredményt.
     *
     * A $anyRestricted a hívó által már frissen lekérdezett korlátozás-állapot
     * (lásd DiscoverService::likeEligibility()); null esetén itt kérdezzük le.
     *
     * A $anyRestricted a hívó által már frissen lekérdezett korlátozás-állapot
     * (lásd DiscoverService::likeEligibility()); null esetén itt kérdezzük le.
     *
     * @throws MonthlyLikeLimitReachedException
     * @throws MatchAlreadyExistsException ha a két user már matchelve van
     * @throws UserBlockedException
     * @throws UserRestrictedException
     */
    public function likeUser(User $user, int $likedUserId, ?bool $anyRestricted = null): LikeOutcome
    {
        $this->assertMayMatchWith($user, $likedUserId, $anyRestricted);

        // A cache-elt matchlista (nem külön DynamoDB-olvasás): a Felfedezés
        // úgyis ezt kéri, és a match létrejöttekor/megszűnésekor törlődik.
        if ($this->getMatchedUserIds($user->id)->contains($likedUserId)) {
            throw new MatchAlreadyExistsException(__('matches.already_matched'));
        }

        $this->likeQuota->consume($user);

        try {
            $isNewLike = DynamoUserLike::record($user->id, $likedUserId);
        } catch (Throwable $e) {
            // A sikertelen (pl. DynamoDB-hibás) lájk ne fogyassza a keretet.
            $this->likeQuota->release($user);

            throw $e;
        }

        if (! $isNewLike) {
            $this->likeQuota->release($user);
        }

        if (! DynamoUserLike::exists($likedUserId, $user->id)) {
            return LikeOutcome::Liked;
        }

        try {
            $this->createMatch($user->id, $likedUserId, notifyInitiator: false);
        } catch (MatchAlreadyExistsException) {
            // A match létezik: vagy a másik fél egyidejű lájkja hozta létre,
            // vagy ez ismételt kattintás volt - az eredmény mindkét esetben ugyanaz.
        }

        return LikeOutcome::Matched;
    }

    /**
     * A blokk-/korlátozás-ellenőrzés a havi számláló növelése ELŐTT fut,
     * hogy egy eleve sikertelen match-kísérlet ne fogyasszon a havi
     * keretből. "Pending review" korlátozás alatt (lásd
     * UserSafetyService::restrict()) egyik irányban sem hozható létre ÚJ
     * match/lájk - a meglévő matchek/beszélgetések ettől függetlenül tovább
     * működnek.
     *
     * @throws InvalidArgumentException
     * @throws UserBlockedException
     * @throws UserRestrictedException
     */
    private function assertMayMatchWith(User $user, int $matchedUserId, ?bool $anyRestricted = null): void
    {
        if ($user->id === $matchedUserId) {
            throw new InvalidArgumentException(__('matches.cannot_match_self'));
        }

        if ($this->userSafetyService->isBlocked($user->id, $matchedUserId)) {
            throw new UserBlockedException(__('matches.cannot_match_user'));
        }

        if ($anyRestricted ?? $this->userSafetyService->isAnyRestricted($user->id, $matchedUserId)) {
            throw new UserRestrictedException(__('matches.cannot_match_user'));
        }
    }

    /**
     * Admin "cache ürítése" művelethez - a user havi lájk-számlálója és a
     * cache-elt matchlistája.
     */
    public function forgetCachedDataForUser(User $user): void
    {
        $this->likeQuota->forget($user);
        DynamoUserMatch::forgetMatchedUserIds($user->id);
    }

    /**
     * Match létrehozása két user között.
     *
     * A match mindkét user "oldaláról" elmentésre kerül (user_id / matched_user_id
     * párként megfordítva is), hogy a lekérdezés bármelyik userId alapján lehetséges legyen.
     * A két rekord DynamoDB tranzakcióban (TransactWriteItems) kerül be, hogy vagy
     * mindkettő sikerüljön, vagy egyik se maradjon félkész (aszimmetrikus) állapotban.
     * A Put-okon lévő feltétel (attribute_not_exists) biztosítja, hogy ugyanaz a két
     * user ne match-elődhessen le duplán.
     *
     * @throws MatchAlreadyExistsException
     */
    public function createMatch(int $userId, int $matchedUserId, bool $notifyInitiator = true): Collection
    {
        if ($userId === $matchedUserId) {
            throw new InvalidArgumentException(__('matches.cannot_match_self'));
        }

        $matchId = DynamoUserMatch::matchIdFor($userId, $matchedUserId);
        $now = now();
        $matchedAt = $now->toIso8601String();

        // A régiót itt, a match létrejöttekor fagyasztjuk le (users.default_region_code
        // - lásd App\Models\DynamoUserMatch docblockja), NEM élő lookup minden
        // üzenetküldéskor - így egy user utólagos régióváltása nem téríti el egy
        // már folyamatban lévő beszélgetés tárolási helyét.
        $userRegionCode = User::findCached($userId)?->default_region_code;
        $matchedUserRegionCode = User::findCached($matchedUserId)?->default_region_code;

        $matches = collect([
            [$userId, $matchedUserId, $userRegionCode, $matchedUserRegionCode],
            [$matchedUserId, $userId, $matchedUserRegionCode, $userRegionCode],
        ])->map(fn (array $pair) => new DynamoUserMatch([
            'user_id' => $pair[0],
            'matched_user_id' => $pair[1],
            'match_id' => $matchId,
            'matched_at' => $matchedAt,
            // Lásd countMatchesCreatedBetween() docblockja - a
            // DynamoUserMatch::DAY_BUCKET_INDEX GSI hash kulcsa, naponkénti Query-hez.
            'day_bucket' => $now->toDateString(),
            'home_region_code' => $pair[2],
            'peer_region_code' => $pair[3],
        ]));

        $table = (new DynamoUserMatch)->getTable();

        try {
            DynamoDb::client()->transactWriteItems([
                'TransactItems' => $matches->map(fn (DynamoUserMatch $match) => [
                    'Put' => [
                        'TableName' => $table,
                        'Item' => DynamoDb::marshalItem($match->getAttributes()),
                        // Csak akkor írja be, ha ezzel a user_id + matched_user_id kulccsal
                        // még nem létezik rekord - így nem hozható létre duplán ugyanaz a match.
                        'ConditionExpression' => 'attribute_not_exists(user_id)',
                    ],
                ])->all(),
            ]);
        } catch (DynamoDbException $e) {
            if ($this->isConditionalCheckFailure($e)) {
                throw new MatchAlreadyExistsException(__('matches.already_matched'), previous: $e);
            }

            throw $e;
        }

        DynamoUserMatch::forgetMatchedUserIds($userId, $matchedUserId);
        // A két user azonnal figyelheti egymás online-státuszát a
        // booker-node-on - lásd PresenceService::grantMutualWatch().
        $this->presenceService->grantMutualWatch($userId, $matchedUserId);

        $this->notifyNewMatch($userId, $matchedUserId, $notifyInitiator);

        return $matches->each(fn (DynamoUserMatch $match) => $match->exists = true);
    }

    /**
     * Mindkét fél kap egy "új match" értesítést (lásd App\Services\
     * UserNotificationService) - ugyanazon a csatornán (booker-node
     * real-time réteg + offline push + "Értesítéseim" előzmény), mint egy
     * admin-küldött üzenet. Szándékosan NEM blokkolja/hasalhat el a match
     * létrehozását: ha a Redis publish vagy a DynamoDB write itt hibázna, a
     * try/catch elnyeli (report()-tal naplózva) - a match maga már
     * mindenképp létrejött a fenti transactWriteItems() hívással, egy
     * másodlagos értesítési hiba miatt ezt nem szabad visszavonni/hibáztatni.
     *
     * $notifyInitiator = false: a Felfedezésből másodikként lájkoló fél
     * (lásd likeUser()) nem kap értesítést, mert a match az ő kattintásával
     * jött létre - ő azonnal látja az eredményt.
     */
    private function notifyNewMatch(int $userId, int $matchedUserId, bool $notifyInitiator): void
    {
        try {
            $user = User::findCached($userId);
            $matchedUser = User::findCached($matchedUserId);

            if ($user && $matchedUser) {
                $messages = [$this->newMatchMessage($matchedUser, $user)];

                if ($notifyInitiator) {
                    $messages[] = $this->newMatchMessage($user, $matchedUser);
                }

                // Két címzettnél egy kötegben (lásd UserNotificationService::sendEach()).
                $this->notificationService->sendEach($messages);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array{user_id: int, type: string, title: string, body: string, url: string, related_user_id: int}
     */
    private function newMatchMessage(User $recipient, User $partner): array
    {
        return [
            'user_id' => $recipient->id,
            'type' => UserNotificationService::TYPE_NEW_MATCH,
            'title' => __('notifications.new_match_title'),
            'body' => __('notifications.new_match_body', ['name' => $partner->name]),
            'url' => '/matches',
            'related_user_id' => $partner->id,
        ];
    }

    /**
     * Megállapítja, hogy egy TransactWriteItems hívás azért hiúsult-e meg,
     * mert a Put-okon lévő ConditionExpression nem teljesült (azaz a match már létezik).
     */
    private function isConditionalCheckFailure(DynamoDbException $e): bool
    {
        if ($e->getAwsErrorCode() !== 'TransactionCanceledException') {
            return false;
        }

        return collect($e->get('CancellationReasons'))
            ->contains(fn (array $reason) => ($reason['Code'] ?? null) === 'ConditionalCheckFailed');
    }

    /**
     * Egy időszakban létrejött match-ek száma - App\Services\
     * DailyStatsService használja a napi statisztika-pillanatképhez.
     *
     * Ugyanaz a day_bucket GSI-n keresztüli, naptári naponkénti Query minta,
     * mint DailyDigestService::countLogins() és TransactionAnalyticsService::
     * scanAll()-nál (lásd ott a részletes indoklást, miért nem egy teljes
     * táblás Scan - az a tábla TELJES méretével nő, az időablaktól
     * függetlenül). Egy match létrejötte KÉT fizikai DynamoUserMatch sort ír
     * (mindkét user oldaláról egyet, lásd createMatch()) - ezért match_id
     * szerint dedupolunk, nem a nyers sorszámot adjuk vissza.
     */
    public function countMatchesCreatedBetween(Carbon $from, Carbon $to): int
    {
        $client = DynamoUserMatch::getDynamoDbClientService()->getClient();
        $table = (new DynamoUserMatch)->getTable();

        $matchIds = [];

        foreach (DynamoDayBuckets::between($from, $to) as $dayBucket) {
            $params = [
                'TableName' => $table,
                'IndexName' => DynamoUserMatch::DAY_BUCKET_INDEX,
                'KeyConditionExpression' => 'day_bucket = :bucket',
                'FilterExpression' => 'matched_at BETWEEN :from AND :to',
                'ExpressionAttributeValues' => [
                    ':bucket' => ['S' => $dayBucket],
                    ':from' => ['S' => $from->toIso8601String()],
                    ':to' => ['S' => $to->toIso8601String()],
                ],
                'ProjectionExpression' => 'match_id',
            ];

            foreach (DynamoDbPaginator::each($client, 'query', $params) as $item) {
                if (isset($item['match_id']['S'])) {
                    $matchIds[$item['match_id']['S']] = true;
                }
            }
        }

        return count($matchIds);
    }

    /**
     * A userhez tartozó összes match lekérdezése.
     */
    public function getMatchesForUser(int $userId): Collection
    {
        return DynamoUserMatch::where('user_id', $userId)->get();
    }

    /**
     * A user összes matchelt partnerének id-ja, cache-elve - lásd
     * DynamoUserMatch::matchedUserIds().
     *
     * @return Collection<int, int>
     */
    public function getMatchedUserIds(int $userId): Collection
    {
        return collect(DynamoUserMatch::matchedUserIds($userId));
    }

    /**
     * A user által már lájkolt userek id-ja (lásd DynamoUserLike::likedUserIds(),
     * cache-elve) - a Felfedezés ezeket nem mutatja újra.
     *
     * @return Collection<int, int>
     */
    public function getLikedUserIds(int $userId): Collection
    {
        return collect(DynamoUserLike::likedUserIds($userId));
    }

    /**
     * A "Matches" aloldal "Leválasztás" menüpontja hívja - a letiltással
     * (lásd UserSafetyService::block()) ellentétben ez KIZÁRÓLAG a köztük
     * lévő matchet szünteti meg (mindkét oldali DynamoUserMatch sort
     * és a beszélgetés üzeneteit törli), UserBlock sort NEM hoz létre - a
     * két user tehát elvileg újra összematch-elődhet (pl. a "Felfedezés"
     * oldalon), a letiltással szemben, ami ezt is megakadályozná. Az
     * újra-match ugyanazt a match_id-t kapja (lásd DynamoUserMatch::matchIdFor()),
     * ezért kell az üzeneteket is törölni - különben a régi beszélgetés
     * visszajönne.
     */
    public function unmatch(int $userId, int $otherUserId): void
    {
        DynamoUserMatch::dissolveBetween($userId, $otherUserId);
        $this->presenceService->revokeMutualWatch($userId, $otherUserId);
    }

    /**
     * A userhez tartozó összes match, kiegészítve a matchelt userek
     * alapadataival (név, avatar) - ugyanaz az adatforrás, amit a chat
     * főoldal (ChatController::overview()) és a "Matches" aloldal
     * (MatchController::list()) is megjelenít, hogy a két nézet ne térhessen
     * el egymástól.
     *
     * @return Collection<int, array{user_id: int, name: string, avatar_url: ?string, match_id: string, matched_at: string, has_conversation: bool, last_message: ?array, same_region: bool}>
     */
    public function getMatchesForUserWithDetails(int $userId): Collection
    {
        return $this->matchDetails($this->recentMatches($userId));
    }

    /**
     * Ugyanez a lista kurzoros lapozással (az API-hoz): a lapok a
     * getMatchesForUserWithDetails() sorrendjét követik (legutóbbi aktivitás
     * szerint csökkenő, azonos időpontnál a match_id szerint), és együtt
     * ugyanazt a - config('chat.max_listed_matches')-re korlátozott -
     * halmazt adják. A kurzor átlátszatlan szöveg (az utolsó elem aktivitása
     * és match_id-ja): ha közben új üzenet érkezik, az érintett match előrébb
     * kerül, a lapozás ettől nem akad el, legfeljebb egy match kimarad vagy
     * kétszer látszik. A felfüggesztett vagy törölt partnerek a lapról
     * kiszűrődnek, ezért egy lap a kért darabszámnál rövidebb lehet - a
     * következő lapot a next_cursor jelzi, nem a lap hossza.
     *
     * @return array{matches: Collection<int, array<string, mixed>>, next_cursor: ?string}
     *
     * @throws InvalidArgumentException érvénytelen kurzornál
     */
    public function getMatchesPageWithDetails(int $userId, int $limit, ?string $cursor = null): array
    {
        $recent = $this->recentMatches($userId);

        if ($cursor !== null) {
            [$activity, $matchId] = $this->decodeMatchCursor($cursor);

            $recent = $recent->filter(fn (DynamoUserMatch $match): bool => $this->compareActivity($match->last_message_at ?? $match->matched_at, $match->match_id, $activity, $matchId) < 0)->values();
        }

        $page = $recent->take($limit)->values();
        $last = $page->last();
        $nextCursor = $recent->count() > $limit && $last !== null
            ? $this->encodeMatchCursor($last->last_message_at ?? $last->matched_at, $last->match_id)
            : null;

        return ['matches' => $this->matchDetails($page), 'next_cursor' => $nextCursor];
    }

    /**
     * A legutóbbi aktivitás szerinti legfrissebb config('chat.
     * max_listed_matches') darab - lásd ott. Az ISO 8601 időbélyegek (mind
     * UTC) szövegként is időrendben rendezhetők; az azonos időpontúak a
     * match_id szerint, hogy a sorrend (és így a kurzor) determinisztikus legyen.
     *
     * @return Collection<int, DynamoUserMatch>
     */
    private function recentMatches(int $userId): Collection
    {
        return $this->getMatchesForUser($userId)
            ->sort(fn (DynamoUserMatch $a, DynamoUserMatch $b): int => $this->compareActivity($b->last_message_at ?? $b->matched_at, $b->match_id, $a->last_message_at ?? $a->matched_at, $a->match_id))
            ->take((int) config('chat.max_listed_matches'))
            ->values();
    }

    /**
     * Két match sorrendi összehasonlítása (aktivitás, majd match_id).
     */
    private function compareActivity(string $activityA, string $matchIdA, string $activityB, string $matchIdB): int
    {
        return [strcmp($activityA, $activityB), strcmp($matchIdA, $matchIdB)] <=> [0, 0];
    }

    private function encodeMatchCursor(string $activity, string $matchId): string
    {
        return rtrim(strtr(base64_encode(json_encode([$activity, $matchId], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException
     */
    private function decodeMatchCursor(string $cursor): array
    {
        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($decoded) || count($decoded) !== 2 || ! is_string($decoded[0] ?? null) || ! is_string($decoded[1] ?? null)) {
            throw new InvalidArgumentException('Érvénytelen match-kurzor.');
        }

        return [$decoded[0], $decoded[1]];
    }

    /**
     * A match-sorok kiegészítése a partnerek adataival.
     *
     * @param  Collection<int, DynamoUserMatch>  $matches
     * @return Collection<int, array{user_id: int, name: string, avatar_url: ?string, match_id: string, matched_at: string, has_conversation: bool, last_message: ?array, same_region: bool}>
     */
    private function matchDetails(Collection $matches): Collection
    {
        $this->prefetchMatchedUserCaches($matches->pluck('matched_user_id'));

        // A felfüggesztett userek a többiek számára láthatatlanok (lásd
        // User::suspendedAmong()) - a match megmarad, a fellebbezés elfogadása után újra látszik.
        ['suspended' => $suspendedIds, 'names' => $matchedUsers] = $this->suspendedIdsAndNames($matches->pluck('matched_user_id'));
        $matches = $matches->reject(fn (DynamoUserMatch $match) => $suspendedIds->contains((int) $match->matched_user_id))->values();

        $avatarUrls = $this->matchedUserAvatarUrls($matches->pluck('matched_user_id'));
        // Csak multi-region deploynál kell (lásd isSameRegion()) - ott egy
        // csoportos cache-olvasással, matchenkénti külön olvasás helyett.
        $userRegions = config('region-guard.region')
            ? UserRegion::cachedMany($matches->pluck('matched_user_id'))
            : collect();

        return $matches
            ->map(function (DynamoUserMatch $match) use ($matchedUsers, $avatarUrls, $userRegions) {
                $matchedUser = $matchedUsers->get($match->matched_user_id);

                // A matchelt user időközben törölhette a fiókját - ilyenkor
                // ne jelenjen meg a listában.
                if (! $matchedUser) {
                    return null;
                }

                $hasConversation = $match->last_message_at !== null;
                // Az előnézet a match-soron denormalizált (nincs TTL-je), az
                // üzenet viszont config('chat.message_ttl_seconds') után lejár
                // - a lejárt üzenet szövegét már le sem küldjük; a beszélgetés
                // az oldalsávban marad (sorrend/időbélyeg változatlan).
                $lastMessageExpired = $hasConversation && Carbon::parse($match->last_message_at)
                    ->addSeconds((int) config('chat.message_ttl_seconds'))
                    ->isPast();

                return [
                    'user_id' => $matchedUser['id'],
                    'name' => $matchedUser['name'],
                    'avatar_url' => $avatarUrls->get($matchedUser['id']),
                    'match_id' => $match->match_id,
                    'matched_at' => $match->matched_at,
                    'has_conversation' => $hasConversation,
                    'last_message' => $hasConversation ? [
                        // Az utolsó üzenet id-ja (sort_key) - a kliens ezzel
                        // kéri le egy real-time esemény után csak az újabb
                        // üzeneteket (lásd ChatService::getConversation()
                        // "after" kurzora). A mező bevezetése előtt írt
                        // előnézeteken null.
                        'id' => $match->last_message_id,
                        'body' => $lastMessageExpired ? null : $match->last_message_body,
                        'sender_id' => $match->last_message_sender_id,
                        'created_at' => $match->last_message_at,
                        'read' => (bool) $match->last_message_read,
                        'expired' => $lastMessageExpired,
                    ] : null,
                    'same_region' => $this->isSameRegion($userRegions->get($matchedUser['id'])),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * A booker-node presence-rendszere (lásd a booker-node repó
     * docs/PRESENCE.md-jét) régiónként külön Redis-t/pub-sub csatornát
     * feltételez - egy másik régióban lévő matchre kért `subscribe_presence`
     * sosem kapna választ, ami hamis, tartós "offline"-t mutatna. Ehelyett a
     * kliens (chat.js) a 'same_region' flaget használva EL SEM KÜLDI a
     * presence-kérést cross-region matchekre - ilyenkor a meglévő
     * presenceState() 'unknown'-t ad (se online, se offline), pont mint
     * amikor maga a real-time réteg nem elérhető.
     *
     * Ismeretlen (még sosem megerősített) célzott-user régió, vagy
     * konfigurálatlan region-guard esetén szándékosan "same region"-t adunk
     * vissza - ne rejtsük el feleslegesen a presence-t, csak akkor, ha
     * TÉNYLEGESEN tudjuk, hogy a másik user más régióban van.
     */
    private function isSameRegion(?UserRegion $matchedUserRegion): bool
    {
        $ownRegion = config('region-guard.region');

        if (! $ownRegion) {
            return true;
        }

        return ($matchedUserRegion?->region_code ?? $ownRegion) === $ownRegion;
    }

    /**
     * A matchlista partnereinek felfüggesztés-, név-, profil- (és több
     * régiónál régió-) cache-e EGY Redis-körben (MGET) a memóba: a lista
     * összerakása (suspendedIdsAndNames(), Profile::
     * cachedMany(), UserRegion::cachedMany()) így a memóból olvas, és csak a
     * hiányzó kulcsokat tölti adatbázisból. Korábban ez 3-4 külön MGET volt
     * minden áttekintés-hívásnál (a chat-oldal booker-node nélkül 20 mp-enként
     * kéri).
     *
     * @param  Collection<int, int|string>  $userIds
     */
    private function prefetchMatchedUserCaches(Collection $userIds): void
    {
        $userIds = $userIds->map(fn (int|string $id) => (int) $id)->unique()->values();

        if ($userIds->isEmpty()) {
            return;
        }

        $keys = $userIds->flatMap(fn (int $id) => array_filter([
            User::suspendedCacheKey($id),
            User::nameCacheKey($id),
            Profile::cacheKey($id),
            config('region-guard.region') ? UserRegion::cacheKey($id) : null,
        ]));

        Cache::memo()->many($keys->values()->all());
    }

    /**
     * A matchelt userek közül a felfüggesztettek id-ja és a többiek "id" +
     * "name" párosai, a két userenkénti cache-ből (User::suspendedCacheKey(),
     * User::nameCacheKey()). A kulcsokat a prefetchMatchedUserCaches() már a
     * memóba olvasta, így itt nincs újabb Redis-kör; a bármelyik cache-ből
     * hiányzó userekre EGYETLEN users-lekérdezés fut (id, name, suspended_at),
     * és az tölti vissza mindkét cache-t. Korábban a felfüggesztés
     * (User::suspendedAmong()) és a név külön-külön kérdezte le ugyanazt az
     * ID-halmazt.
     *
     * A bejegyzéseket a User::booted() hookjai törlik, ha a user neve vagy
     * felfüggesztése változik, vagy a fiókja törlődik. Hiányzó (pl. törölt)
     * userre a felfüggesztés-jelző 0, név-bejegyzés nem készül.
     *
     * Ez a ChatController::overview() minden hívásánál lefut (a chat oldal
     * minden megnyitásakor ÉS minden bejövő real-time üzenetnél - lásd
     * resources/js/chat.js onIncomingMessage()), miközben a user neve
     * gyakorlatilag változatlan.
     *
     * @param  Collection<int, int|string>  $userIds
     * @return array{suspended: Collection<int, int>, names: Collection<int, array{id: int, name: string}>}
     */
    private function suspendedIdsAndNames(Collection $userIds): array
    {
        $userIds = $userIds->map(fn (int|string $id) => (int) $id)->unique()->values();

        if ($userIds->isEmpty()) {
            return ['suspended' => collect(), 'names' => collect()];
        }

        $cached = Cache::memo()->many($userIds->flatMap(fn (int $id) => [User::suspendedCacheKey($id), User::nameCacheKey($id)])->all());

        $flags = $userIds->mapWithKeys(fn (int $id) => [$id => $cached[User::suspendedCacheKey($id)] ?? null]);
        $names = $userIds->mapWithKeys(fn (int $id) => [$id => $cached[User::nameCacheKey($id)] ?? null]);
        $missingIds = $userIds->filter(fn (int $id) => $flags[$id] === null || $names[$id] === null)->values();

        if ($missingIds->isNotEmpty()) {
            $loaded = User::whereIn('id', $missingIds)->get(['id', 'name', 'suspended_at'])->keyBy('id');

            $missingFlags = $missingIds->filter(fn (int $id) => $flags[$id] === null)
                ->mapWithKeys(fn (int $id) => [$id => $loaded->get($id)?->suspended_at !== null ? 1 : 0]);
            $missingNames = $missingIds->filter(fn (int $id) => $names[$id] === null && $loaded->has($id))
                ->mapWithKeys(fn (int $id) => [$id => $loaded->get($id)->name]);

            // A memón át (lásd User::booted()), cache-enként egy Redis-körben.
            BatchedCachePut::many($missingFlags->mapWithKeys(fn (int $flag, int $id) => [User::suspendedCacheKey($id) => $flag])->all(), User::SUSPENDED_CACHE_TTL_SECONDS);
            BatchedCachePut::many($missingNames->mapWithKeys(fn (string $name, int $id) => [User::nameCacheKey($id) => $name])->all(), User::NAME_CACHE_TTL_SECONDS);

            $flags = $flags->replace($missingFlags);
            $names = $names->replace($missingNames);
        }

        $suspended = $flags->filter(fn (mixed $flag) => (int) $flag === 1)->keys()->values();

        return [
            'suspended' => $suspended,
            'names' => $names
                ->filter(fn (mixed $name, int $id) => $name !== null && ! $suspended->contains($id))
                ->map(fn (mixed $name, int $id) => ['id' => $id, 'name' => (string) $name]),
        ];
    }

    /**
     * A matchelt userek profilkép URL-je (user_id => url|null), a Profile
     * user_id szerinti cache-éből (Profile::cachedMany(), lásd
     * App\Models\Concerns\CachedByUserId) - az avatar_path ritkán változik
     * (lásd Profile::avatarUrl(): mentéskor mindig ugyanazt a fájlnevet
     * írja felül), a Profile mentése pedig eldobja a cache-bejegyzést.
     *
     * @param  Collection<int, int>  $userIds
     * @return Collection<int, ?string>
     */
    private function matchedUserAvatarUrls(Collection $userIds): Collection
    {
        $userIds = $userIds->unique()->values();

        if ($userIds->isEmpty()) {
            return collect();
        }

        return Profile::cachedMany($userIds)->map(fn (?Profile $profile) => $profile?->avatarUrl());
    }
}
