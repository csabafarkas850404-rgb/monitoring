<?php

namespace App\Services;

use App\Jobs\BroadcastNotificationJob;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\DynamoBatchDelete;
use App\Support\DynamoBatchWrite;
use App\Support\DynamoQuery;
use App\Support\RealtimeClient;
use App\Support\RegionalRedis;
use App\Support\SortableId;
use BaoPham\DynamoDb\DynamoDbQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

/**
 * Egy usernek szóló értesítés (admin által küldött, vagy rendszer-esemény,
 * pl. új match) - két, egymást kiegészítő úton jut el a userhez:
 *
 * 1. Perzisztens előzmény (DynamoUserNotification, "notifications" tábla) -
 *    ezt a user bármikor visszanézheti (lásd NotificationController), attól
 *    függetlenül, hogy éppen csatlakozva volt-e, vagy volt-e push-engedélye.
 * 2. Élő kézbesítés a booker-node real-time rétegen keresztül (Redis
 *    pub/sub -> websocket, ha a user épp csatlakozva van; ha a PUBLISH-t
 *    senki nem kapta meg, FCM push, lásd App\Services\OfflinePushDispatcher)
 *    - UGYANAZ a minta, mint a chat "new_message" eseményénél (lásd
 *    /admin/docs/chat 3. pont, App\Services\ChatService::publishNewMessageEvent()).
 *
 * Az élő kézbesítés (pub/sub) és a címzett olvasatlan-számlálójának törlése
 * a CÍMZETT aktuális régiójának Redis-ébe megy (App\Support\RegionalRedis,
 * ugyanaz a szabály, mint a ChatService-nél) - egy új match értesítését
 * gyakran a MÁSIK fél kérése írja, akit egy másik datacenter szolgál ki. A
 * "notifications" DynamoDB tábla célállapotban Global Table (lásd
 * /admin/docs/databases 7. pont), így a perzisztens előzmény bármelyik régióból
 * olvasható.
 */
class UserNotificationService
{
    public function __construct(private readonly OfflinePushDispatcher $offlinePushDispatcher) {}

    /**
     * Legfeljebb ennyi értesítést számol/dolgoz fel egyszerre a
     * getUnreadCount(), a markAllAsRead() és a consumeUnreadOfType() - a
     * harang-badge ennél többet úgysem jelez érdemben.
     */
    private const int UNREAD_COUNT_LIMIT = 200;

    public const TYPE_ADMIN_MESSAGE = 'admin_message';

    public const TYPE_NEW_MATCH = 'new_match';

    /**
     * Egy konkrét usernek küldött értesítés - ezt hívja a sendToAllUsers()
     * (App\Jobs\BroadcastNotificationJob-on keresztül) userenként, illetve
     * bármelyik más, egy-egy usernek szóló rendszer-esemény (pl. új match).
     *
     * A $relatedUserId egy másik userre mutató, típus-specifikus hivatkozás
     * (pl. TYPE_NEW_MATCH esetén a matchelt user id-ja) - lásd
     * MatchesService::notifyNewMatch() és consumeUnreadOfType() docblockját,
     * ami ez alapján tudja megmondani a "Matches" aloldalnak, MELYIK
     * kártyá(ka)t kell újnak jelölnie.
     */
    public function sendToUser(User $user, string $type, string $title, string $body, ?string $url = null, ?int $senderAdminId = null, ?int $relatedUserId = null): DynamoUserNotification
    {
        $notification = $this->persist($user->id, $type, $title, $body, $url, $senderAdminId, $relatedUserId);

        $this->publishLiveEvent($notification);

        return $notification;
    }

    /**
     * Ugyanaz az értesítés több usernek (a BroadcastNotificationJob egy
     * lapja): a DynamoDB-írás BatchWriteItem-mel (25 elem/hívás), az
     * olvasatlan-számlálók eldobása Redis-kapcsolatonként egyetlen DEL-lel,
     * az élő események régiónként egy pipeline-ban - userenként három
     * külön hívás helyett. Akinek az eseményét a pipeline szerint egyetlen
     * booker-node sem kapta meg, az push-t kap (ha nem pollozó-online, lásd
     * App\Services\OfflinePushDispatcher).
     *
     * @param  Collection<int, int>  $userIds
     */
    public function sendToUsers(Collection $userIds, string $type, string $title, string $body, ?string $url = null, ?int $senderAdminId = null): void
    {
        if ($userIds->isEmpty()) {
            return;
        }

        $this->deliver($userIds->map(fn (int $userId) => $this->makeNotification($userId, $type, $title, $body, $url, $senderAdminId)));
    }

    /**
     * Több, userenként eltérő tartalmú értesítés egyszerre - pl. az új match
     * mindkét félnek (lásd MatchesService::notifyNewMatch()). Ugyanaz a
     * kötegelt kézbesítés, mint sendToUsers()-nél: egy BatchWriteItem, egy
     * DEL Redis-kapcsolatonként és egy PUBLISH-pipeline régiónként, a
     * userenkénti sendToUser() három-három külön hívása helyett.
     *
     * @param  list<array{user_id: int, type: string, title: string, body: string, url?: ?string, related_user_id?: ?int}>  $messages
     */
    public function sendEach(array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $this->deliver(collect($messages)->map(fn (array $message) => $this->makeNotification(
            $message['user_id'],
            $message['type'],
            $message['title'],
            $message['body'],
            $message['url'] ?? null,
            null,
            $message['related_user_id'] ?? null,
        )));
    }

    /**
     * @param  Collection<int, DynamoUserNotification>  $notifications
     */
    private function deliver(Collection $notifications): void
    {
        $userIds = $notifications->map(fn (DynamoUserNotification $notification) => (int) $notification->user_id)->unique()->values();

        DynamoBatchWrite::putModels($notifications);

        $regionCodes = config('region-guard.region')
            ? UserRegion::cachedMany($userIds)->map(fn (?UserRegion $userRegion) => $userRegion?->region_code)
            : collect();
        $connectionFor = fn (int $userId, string $purpose): string => RegionalRedis::connectionForRegion($regionCodes->get($userId), $purpose);

        foreach ($userIds->groupBy(fn (int $userId) => $connectionFor($userId, 'default')) as $connection => $connectionUserIds) {
            Redis::connection($connection)->del(...$connectionUserIds->map(fn (int $userId) => $this->unreadCountCacheKey($userId))->all());
        }

        foreach ($notifications->groupBy(fn (DynamoUserNotification $notification) => (string) $regionCodes->get($notification->user_id)) as $regionCode => $regionNotifications) {
            $regionCode = $regionCode === '' ? null : $regionCode;
            $regionNotifications = $regionNotifications->values();

            $receivers = RealtimeClient::publishToUsers(
                RegionalRedis::connectionForRegion($regionCode, 'pubsub'),
                config('notifications.notify_channel_prefix'),
                $regionNotifications->map(fn (DynamoUserNotification $notification) => [$notification->user_id, $this->liveEventPayload($notification)])->all(),
            );

            $this->offlinePushDispatcher->dispatchForNotifications($regionNotifications, $receivers, $regionCode);
        }
    }

    /**
     * Mindenkinek szóló (admin) értesítés - aszinkron, chunkolt job-on
     * keresztül (lásd App\Jobs\BroadcastNotificationJob docblockja, miért
     * nem szinkron itt).
     */
    public function sendToAllUsers(string $type, string $title, string $body, ?string $url = null, ?int $senderAdminId = null): void
    {
        BroadcastNotificationJob::dispatch($type, $title, $body, $url, $senderAdminId);
    }

    /**
     * A userhez tartozó értesítések lekérdezése, legújabb elöl - ugyanaz a
     * natív ScanIndexForward=false Query minta, mint PaymentRecordService::
     * getForUser()-nél.
     *
     * A lejárt (expires_at, config('notifications.ttl_days')) értesítéseket
     * kiszűri: a DynamoDB TTL-törlés késleltetett, addig a lejárt elem is
     * visszajönne (és beleszámítana az olvasatlan-számlálóba) - ugyanaz, mint
     * ChatService::withoutExpired(). A Limit a szűrés ELŐTT számol, de ez nem
     * torzít: állandó TTL mellett a lejártak a legrégebbiek, a lap végén.
     */
    public function getForUser(int $userId, int $limit = 50): Collection
    {
        // @var: lásd App\Support\DynamoQuery docblockja (IDE-segítség a
        // csomag imprecíz Builder-típusa miatt).
        /** @var DynamoDbQueryBuilder $rawQuery */
        $rawQuery = DynamoUserNotification::query()
            ->where('user_id', $userId)
            ->where('expires_at', '>', now()->timestamp);

        return DynamoQuery::reverseChronological($rawQuery)->limit($limit)->get();
    }

    /**
     * Az értesítések egy lapja kurzoros lapozáshoz (mobil API): legfeljebb
     * $limit darab, legújabb elöl, a $beforeSortKey-nél régebbiek. A lejárt
     * értesítéseket kiszűri (lásd getForUser()). A next_cursor a lap utolsó
     * elemének sort_key-e, ha van még régebbi elem; különben null.
     *
     * @return array{notifications: Collection<int, DynamoUserNotification>, next_cursor: ?string}
     */
    public function getPageForUser(int $userId, int $limit, ?string $beforeSortKey = null): array
    {
        /** @var DynamoDbQueryBuilder $rawQuery */
        $rawQuery = DynamoUserNotification::query()
            ->where('user_id', $userId)
            ->where('expires_at', '>', now()->timestamp);

        if ($beforeSortKey !== null) {
            $rawQuery->where('sort_key', '<', $beforeSortKey);
        }

        $page = DynamoQuery::reverseChronological($rawQuery)->limit($limit + 1)->get();
        $notifications = $page->take($limit)->values();

        return [
            'notifications' => $notifications,
            'next_cursor' => $page->count() > $limit ? $notifications->last()?->sort_key : null,
        ];
    }

    /**
     * Az olvasatlan értesítések száma - mivel markAsRead()/markAllAsRead()/
     * consumeUnreadOfType() a megtekintett értesítést TÖRLI (nem csak
     * megjelöli), minden még létező rekord definíció szerint olvasatlan,
     * tehát ez egyszerűen a user teljes (TTL miatt eleve korlátos méretű)
     * partíciójának mérete. Minden oldalbetöltésen lekérdezett (harang-badge)
     * érték, ezért - a chat "unread_count" számlálójával (ChatService::
     * getUnreadCount()) azonos mintán - Redis cache-ben tartjuk, és minden,
     * a partíció tartalmát módosító műveletnél (persist(), markAsRead(),
     * markAllAsRead(), consumeUnreadOfType()) eldobjuk/frissítjük - a TTL
     * (config('notifications.unread_count_cache_seconds')) csak a ritka
     * versenyhelyzetek elavulását korlátozza. Legfeljebb UNREAD_COUNT_LIMIT-ig
     * számol.
     */
    public function getUnreadCount(int $userId): int
    {
        return $this->resolveUnreadCount($userId, Redis::get($this->unreadCountCacheKey($userId)));
    }

    /**
     * A számláló már kiolvasott cache-értékéből (pl. a jelvények közös
     * MGET-jéből, lásd UnreadCountsController) adja a számot; ha hiányzott,
     * a DynamoDB-ből újraszámolja és visszaírja.
     */
    public function resolveUnreadCount(int $userId, ?string $cached): int
    {
        if ($cached !== null) {
            return (int) $cached;
        }

        $count = $this->getForUser($userId, self::UNREAD_COUNT_LIMIT)->count();

        Redis::setex($this->unreadCountCacheKey($userId), (int) config('notifications.unread_count_cache_seconds'), $count);

        return $count;
    }

    public function unreadCountCacheKey(int $userId): string
    {
        return "notifications:unread_count:{$userId}";
    }

    /**
     * Admin "cache ürítése" művelethez, illetve a partíciót módosító
     * metódusok belső hívásához - lásd getUnreadCount() docblockja.
     */
    public function forgetUnreadCountCache(int $userId): void
    {
        // A $userId (NEM feltétlenül a hívó) SAJÁT régiójának Redis-ét kell
        // törölni, hiszen a getUnreadCount() is ott cache-el - lásd a
        // class docblockot.
        Redis::connection(RegionalRedis::connectionFor($userId, 'default'))->del($this->unreadCountCacheKey($userId));
    }

    /**
     * A harang-legördülő gyors előnézete (lásd NotificationController::recent()) -
     * mivel minden létező értesítés olvasatlan (lásd getUnreadCount()
     * docblockja), ez egyszerűen a legutóbbi $limit darab.
     */
    public function getUnreadForUser(int $userId, int $limit = 8): Collection
    {
        return $this->getForUser($userId, $limit);
    }

    /**
     * "Megtekintettnek jelölés" - a korábbi read_at-mezős megjelölés
     * helyett a rekordot MAGÁT töröljük: egy megtekintett értesítésnek nincs
     * több teendője, az előzményt (ha egy usernek tényleg vissza kellene
     * tudnia nézni a régieket is) egy külön, admin-oldali audit-log adja,
     * nem ez a "mit nem néztem még meg" lista.
     */
    public function markAsRead(int $userId, string $sortKey): void
    {
        // Kulcs szerinti törlés előzetes (erős konzisztenciájú) beolvasás
        // nélkül - egy nem létező kulcs törlése no-op, és a kulcs a hívó
        // user_id-ját tartalmazza, más user értesítését nem érheti el.
        DynamoBatchDelete::keys(new DynamoUserNotification, [['user_id' => $userId, 'sort_key' => $sortKey]]);

        $this->forgetUnreadCountCache($userId);
    }

    public function markAllAsRead(int $userId): void
    {
        DynamoBatchDelete::models($this->getForUser($userId, self::UNREAD_COUNT_LIMIT));

        $this->forgetUnreadCountCache($userId);
    }

    /**
     * Az adott típusú értesítéseket mind törli, és visszaadja a hozzájuk
     * tartozó (egyedi) related_user_id-kat - ezt hívja a "Matches" aloldal
     * (lásd MatchController::markSeen()) a megnyitásakor: a válaszból
     * tudja, MELYIK kártyá(ka)t kell "Új"-nak jelölnie, a hívás maga pedig
     * egyúttal el is tünteti ezeket az értesítéseket a harang-legördülőből
     * (lásd getUnreadForUser()).
     *
     * A maradék olvasatlanok számát a már beolvasott lapból a cache-be írja:
     * a hívó (MatchController::markSeen()) rögtön utána a getUnreadCount()-ot
     * kéri, ami így nem olvassa be újra ugyanazt a partíciót. Telt lapnál
     * (lehet még több elem) csak eldobja a cache-t. A hívó maga a user, ezért
     * a saját régiójának Redisébe ír, mint a getUnreadCount().
     *
     * @return Collection<int, int>
     */
    public function consumeUnreadOfType(int $userId, string $type): Collection
    {
        $notifications = $this->getForUser($userId, self::UNREAD_COUNT_LIMIT);
        $consumed = $notifications->where('type', $type);

        DynamoBatchDelete::models($consumed);

        if ($notifications->count() < self::UNREAD_COUNT_LIMIT) {
            Redis::setex(
                $this->unreadCountCacheKey($userId),
                (int) config('notifications.unread_count_cache_seconds'),
                $notifications->count() - $consumed->count(),
            );
        } else {
            $this->forgetUnreadCountCache($userId);
        }

        return $consumed->pluck('related_user_id')->filter()->unique()->values();
    }

    private function persist(int $userId, string $type, string $title, string $body, ?string $url, ?int $senderAdminId, ?int $relatedUserId = null): DynamoUserNotification
    {
        $notification = $this->makeNotification($userId, $type, $title, $body, $url, $senderAdminId, $relatedUserId);

        $notification->save();

        $this->forgetUnreadCountCache($userId);

        return $notification;
    }

    private function makeNotification(int $userId, string $type, string $title, string $body, ?string $url, ?int $senderAdminId, ?int $relatedUserId = null): DynamoUserNotification
    {
        $timestamp = now();

        return new DynamoUserNotification([
            'user_id' => $userId,
            'sort_key' => SortableId::make($timestamp),
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'sender_admin_id' => $senderAdminId,
            'created_at' => $timestamp->toIso8601String(),
            'expires_at' => $timestamp->copy()->addDays((int) config('notifications.ttl_days'))->timestamp,
            'related_user_id' => $relatedUserId,
        ]);
    }

    /**
     * Ha egy kliens-osztály csatornáját egyetlen booker-node sem kapta meg, az
     * osztály tokenjeire a push-ról az OfflinePushDispatcher dönt - lásd
     * ChatService::notifyRecipientOfNewMessage().
     */
    private function publishLiveEvent(DynamoUserNotification $notification): void
    {
        $regionCode = RegionalRedis::regionFor($notification->user_id);

        // Dedikált, prefix nélküli kapcsolat (config/database.php "pubsub",
        // ill. a címzett régiójának *_pubsub párja) - lásd
        // ChatService::publishNewMessageEvent() ugyanezt a mintát.
        $receivers = RealtimeClient::publishToUsers(
            RegionalRedis::connectionForRegion($regionCode, 'pubsub'),
            config('notifications.notify_channel_prefix'),
            [[$notification->user_id, $this->liveEventPayload($notification)]],
        );

        $this->offlinePushDispatcher->dispatchForNotifications(collect([$notification]), $receivers, $regionCode);
    }

    private function liveEventPayload(DynamoUserNotification $notification): string
    {
        return json_encode([
            'notification_id' => $notification->sort_key,
            'recipient_id' => $notification->user_id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'url' => $notification->url,
            'created_at' => $notification->created_at,
        ]);
    }
}
