<?php

namespace App\Services;

use App\Jobs\BroadcastNotificationJob;
use App\Jobs\SendNotificationPushJob;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\DynamoBatchDelete;
use App\Support\DynamoBatchWrite;
use App\Support\DynamoQuery;
use App\Support\RegionalRedis;
use App\Support\SortableId;
use BaoPham\DynamoDb\DynamoDbQueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

/**
 * Egy usernek szóló értesítés (admin által küldött, vagy rendszer-esemény) -
 * két, egymást kiegészítő úton jut el a userhez:
 *
 * 1. Perzisztens előzmény (DynamoUserNotification, "notifications" tábla) -
 *    ezt a user bármikor visszanézheti (lásd NotificationController), attól
 *    függetlenül, hogy volt-e push-engedélye.
 * 2. FCM push (App\Jobs\SendNotificationPushJob), ha a push be van állítva.
 *
 * A címzett olvasatlan-számlálójának törlése a CÍMZETT aktuális régiójának
 * Redis-ébe megy (App\Support\RegionalRedis). A "notifications" DynamoDB tábla
 * célállapotban Global Table (lásd /admin/docs/databases 7. pont), így a
 * perzisztens előzmény bármelyik régióból olvasható.
 */
class UserNotificationService
{
    public function __construct(private readonly PushNotificationService $pushNotificationService) {}

    /**
     * Legfeljebb ennyi értesítést számol/dolgoz fel egyszerre a
     * getUnreadCount(), a markAllAsRead() és a consumeUnreadOfType() - a
     * harang-badge ennél többet úgysem jelez érdemben.
     */
    private const int UNREAD_COUNT_LIMIT = 200;

    public const TYPE_ADMIN_MESSAGE = 'admin_message';

    /**
     * Egy konkrét usernek küldött értesítés - ezt hívja a sendToAllUsers()
     * (App\Jobs\BroadcastNotificationJob-on keresztül) userenként, illetve
     * bármelyik más, egy-egy usernek szóló rendszer-esemény.
     */
    public function sendToUser(User $user, string $type, string $title, string $body, ?string $url = null, ?int $senderAdminId = null): DynamoUserNotification
    {
        $notification = $this->persist($user->id, $type, $title, $body, $url, $senderAdminId);

        $this->dispatchPush($notification);

        return $notification;
    }

    /**
     * Ugyanaz az értesítés több usernek (a BroadcastNotificationJob egy
     * lapja): a DynamoDB-írás BatchWriteItem-mel (25 elem/hívás), az
     * olvasatlan-számlálók eldobása Redis-kapcsolatonként egyetlen DEL-lel -
     * userenként külön hívások helyett.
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

        $notifications->each(fn (DynamoUserNotification $notification) => $this->dispatchPush($notification));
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
     * visszajönne (és beleszámítana az olvasatlan-számlálóba) A Limit a szűrés ELŐTT számol, de ez nem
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
     * Az olvasatlan értesítések száma - mivel markAsRead()/markAllAsRead()
     * a megtekintett értesítést TÖRLI (nem csak
     * megjelöli), minden még létező rekord definíció szerint olvasatlan,
     * tehát ez egyszerűen a user teljes (TTL miatt eleve korlátos méretű)
     * partíciójának mérete. Minden oldalbetöltésen lekérdezett (harang-badge)
     * érték, ezért Redis cache-ben tartjuk, és minden,
     * a partíció tartalmát módosító műveletnél (persist(), markAsRead(),
     * markAllAsRead()) eldobjuk/frissítjük - a TTL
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

    private function persist(int $userId, string $type, string $title, string $body, ?string $url, ?int $senderAdminId): DynamoUserNotification
    {
        $notification = $this->makeNotification($userId, $type, $title, $body, $url, $senderAdminId);

        $notification->save();

        $this->forgetUnreadCountCache($userId);

        return $notification;
    }

    private function makeNotification(int $userId, string $type, string $title, string $body, ?string $url, ?int $senderAdminId): DynamoUserNotification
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
        ]);
    }

    /**
     * FCM push az értesítéshez (minden platformra), ha a push be van állítva.
     */
    private function dispatchPush(DynamoUserNotification $notification): void
    {
        if (! $this->pushNotificationService->isConfigured()) {
            return;
        }

        SendNotificationPushJob::dispatch($notification->user_id, $notification->title, $notification->body, $notification->type, $notification->url, $notification->sort_key);
    }
}
