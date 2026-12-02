<?php

namespace App\Services;

use App\Jobs\SendChatPushJob;
use App\Jobs\SendNotificationPushJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserNotification;
use App\Support\RealtimeClient;
use App\Support\RegionalRedis;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

/**
 * FCM push azoknak a címzetteknek (kliens-osztályonként), akikhez egy chat- vagy
 * értesítés-esemény élőben (websocketen) nem jutott el.
 *
 * A booker-node userenként és kliens-osztályonként (web / natív app, lásd
 * App\Support\RealtimeClient) iratkozik fel a `chat:user:{id}[:app]` és
 * `notify:user:{id}[:app]` csatornákra - csak arra a userre, akinek nála van
 * nyitott websocketje, az app-osztályra pedig csak amíg az app előtérben van
 * (az app `app_state` jelzése). A Laravel mindkét csatornára publikál, és a két
 * PUBLISH visszatérési értéke megmondja osztályonként, hány node-folyamat
 * kapta meg az eseményt. Egy osztály tokenjeire akkor megy push, ha a
 * fogadók száma 0 és a websocket nélküli (HTTP-pollozó) kliense sem él
 * (App\Services\PresenceService::heartbeatActiveUserIds()). Így egy nyitva
 * felejtett böngészőlap nem nyomja el a telefon pushát, a háttérbe tett app
 * pedig - akkor sem, ha a socketje még nyitva van - a sajátját. Lásd
 * /admin/docs/chat 3.5 pont.
 *
 * A telefon pushát egy aktív webes kliens mellett a
 * config('chat.push_mobile_when_web_active') kapcsolja (alapból megy).
 *
 * Korábban egyetlen PUBLISH-érték döntött minden tokenről, még korábban
 * minden node-példány minden eseményt megkapott (pattern-feliratkozás), és a
 * címzettet nem tartó példányok mind lefuttattak egy presence-lekérdezést,
 * offline címzettnél egy zárat is, végül HTTP-n visszahívták a Laravelt: N
 * példánynál üzenetenként ~N-2N Redis-művelet és egy belső kérés.
 *
 * Régióközi címzettnél (lásd App\Support\RegionalRedis) a push-t a címzett
 * régiójának kell kiküldenie, mert az FCM-tokenjei ott vannak
 * (App\Models\DynamoFcmToken a helyi DynamoDB-ben). Ilyenkor a kérés - a
 * már eldöntött platformlistával - a címzett régiójának Redis-ében egy
 * listára kerül (PENDING_KEY), amit az ottani scheduler a
 * `push:dispatch-pending` paranccsal néhány másodpercenként sorba állít -
 * lásd dispatchPending().
 */
class OfflinePushDispatcher
{
    /**
     * A másik régióból érkező push-kérések listája a helyi "default"
     * Redis-kapcsolaton (a Laravel kulcs-előtagjával).
     */
    public const string PENDING_KEY = 'push:pending';

    private const string TYPE_CHAT = 'chat';

    private const string TYPE_NOTIFICATION = 'notification';

    public function __construct(
        private readonly PresenceService $presenceService,
        private readonly PushNotificationService $pushNotificationService,
    ) {}

    /**
     * Egy chat-üzenet publikálás utáni push-döntése.
     *
     * @param  array<string, int>  $receivers  kliens-osztály értéke ('web'/'app') => a PUBLISH fogadóinak száma
     */
    public function dispatchForChatMessage(DynamoMessage $message, array $receivers): void
    {
        if (! $this->pushNotificationService->isConfigured()) {
            return;
        }

        $regionCode = RegionalRedis::regionFor($message->recipient_id);
        $platforms = $this->platformsToPush([$message->recipient_id], [$receivers], $regionCode)[0];

        if ($platforms === []) {
            return;
        }

        $this->send($regionCode, [[
            'type' => self::TYPE_CHAT,
            'sender_id' => $message->sender_id,
            'recipient_id' => $message->recipient_id,
            'match_id' => $message->match_id,
            'platforms' => $platforms,
        ]]);
    }

    /**
     * Ugyanabba a régióba tartozó címzettek értesítéseinek push-döntése - a
     * HTTP-heartbeat ellenőrzés egyetlen pipeline-ban dől el (egy admin-broadcast
     * egy lapja akár 200 címzett).
     *
     * @param  Collection<int, DynamoUserNotification>  $notifications
     * @param  list<array<string, int>>  $receivers  értesítésenként (azonos sorrendben) a fogadók száma osztályonként
     */
    public function dispatchForNotifications(Collection $notifications, array $receivers, ?string $regionCode): void
    {
        if ($notifications->isEmpty() || ! $this->pushNotificationService->isConfigured()) {
            return;
        }

        $notifications = $notifications->values();
        $platformsByIndex = $this->platformsToPush($notifications->pluck('user_id')->all(), $receivers, $regionCode);

        $requests = $notifications
            ->map(fn (DynamoUserNotification $notification, int $index) => [
                'type' => self::TYPE_NOTIFICATION,
                'recipient_id' => $notification->user_id,
                'title' => $notification->title,
                'body' => $notification->body,
                'notification_type' => $notification->type,
                'url' => $notification->url,
                'notification_id' => $notification->sort_key,
                'platforms' => $platformsByIndex[$index],
            ])
            ->reject(fn (array $request) => $request['platforms'] === [])
            ->values()
            ->all();

        $this->send($regionCode, $requests);
    }

    /**
     * Eseményenként azok az FCM-platformok, amelyekre push kell. Egy
     * kliens-osztály "élő", ha a PUBLISH-ét valaki megkapta, vagy a websocket
     * nélküli kliensének HTTP-heartbeatje él; a heartbeat-lekérdezés csak a 0
     * fogadós osztályokat tartalmazó eseményekre és egyetlen pipeline-ban fut.
     * Az élő osztály platformjaira nem megy push - kivéve a mobilra, ha az
     * aktív webes kliens mellett is kérik (config('chat.push_mobile_when_web_active')).
     *
     * @param  list<int>  $userIds  eseményenként a címzett
     * @param  list<array<string, int>>  $receivers  eseményenként a fogadók száma osztályonként
     * @return list<list<string>>
     */
    private function platformsToPush(array $userIds, array $receivers, ?string $regionCode): array
    {
        $clients = RealtimeClient::cases();
        $silentUserIds = [];

        foreach ($userIds as $index => $userId) {
            foreach ($clients as $client) {
                if (($receivers[$index][$client->value] ?? 0) === 0) {
                    $silentUserIds[] = $userId;

                    break;
                }
            }
        }

        $heartbeatActive = $this->presenceService->heartbeatActiveUserIds(
            array_values(array_unique($silentUserIds)),
            $clients,
            RegionalRedis::connectionForRegion($regionCode, 'pubsub'),
        );

        $mobileWhenWebActive = (bool) config('chat.push_mobile_when_web_active');
        $platformsByIndex = [];

        foreach ($userIds as $index => $userId) {
            $live = [];

            foreach ($clients as $client) {
                $live[$client->value] = ($receivers[$index][$client->value] ?? 0) > 0
                    || in_array($userId, $heartbeatActive[$client->value], true);
            }

            $platforms = [];

            foreach ($clients as $client) {
                if ($live[$client->value]) {
                    continue;
                }

                if ($client === RealtimeClient::App && ! $mobileWhenWebActive && $live[RealtimeClient::Web->value]) {
                    continue;
                }

                $platforms = [...$platforms, ...$client->pushPlatforms()];
            }

            $platformsByIndex[$index] = $platforms;
        }

        return $platformsByIndex;
    }

    /**
     * A másik régióból érkezett push-kérések sorba állítása - a
     * `push:dispatch-pending` ütemezett parancs hívja (csak több régiós
     * futtatásnál, lásd routes/console.php). Egy futás legfeljebb $limit
     * kérést dolgoz fel, hogy egy feltorlódott lista se fogja le a
     * scheduler-t; a maradékot a következő futás viszi.
     */
    public function dispatchPending(int $limit = 1000): int
    {
        $redis = Redis::connection('default');
        $dispatched = 0;

        while ($dispatched < $limit) {
            $batch = $redis->lpop(self::PENDING_KEY, min(100, $limit - $dispatched));

            if (! $batch) {
                break;
            }

            foreach ((array) $batch as $json) {
                $this->dispatchLocally(json_decode($json, true));
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     */
    private function send(?string $regionCode, array $requests): void
    {
        if ($requests === []) {
            return;
        }

        $connection = RegionalRedis::connectionForRegion($regionCode, 'default');

        if ($connection === 'default') {
            foreach ($requests as $request) {
                $this->dispatchLocally($request);
            }

            return;
        }

        Redis::connection($connection)->rpush(self::PENDING_KEY, ...array_map(fn (array $request) => json_encode($request), $requests));
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function dispatchLocally(array $request): void
    {
        if ($request['type'] === self::TYPE_CHAT) {
            SendChatPushJob::dispatch($request['sender_id'], $request['recipient_id'], $request['match_id'], $request['platforms'] ?? []);

            return;
        }

        // A notification_id és a platforms a régi (még a listán lévő)
        // kérésekből hiányozhat: a hiányzó platformlista minden platformot jelent.
        SendNotificationPushJob::dispatch($request['recipient_id'], $request['title'], $request['body'], $request['notification_type'], $request['url'], $request['notification_id'] ?? null, $request['platforms'] ?? []);
    }
}
