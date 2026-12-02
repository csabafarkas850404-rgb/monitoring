<?php

namespace App\Services;

use App\Support\RealtimeClient;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;

/**
 * A booker-node websocket-alapú presence-modelljébe (lásd
 * booker-node/docs/PRESENCE.md és config/presence.php) ír bele egy plusz,
 * mindig-jelen lévő "tagot" a userhez tartozó "{prefix}live:{user_id}" Redis
 * SORTED SET-be - amíg a felhasználó BÁRMELYIK oldalon nyitva tartja a
 * böngészőt (resources/js/app.js sitewide heartbeat, nem csak a /chat
 * oldalon), a booker-node isOnline()/getOnlineMap() ettől is online-nak
 * látja, kód nélkül, mert a sorted set üres/nem-üres állapota dönt.
 *
 * A tényleges "user_id -> régió" Redis-routing (App\Support\RegionalRedis,
 * lásd ChatService/UserNotificationService) az írásnál NEM kell: a heartbeatet
 * mindig a user saját régiója kapja, és a presence Redis-modell booker-node
 * oldalon sincs régiónként szétosztva (lásd PRESENCE.md). Egyetlen kivétel az
 * olvasás egy MÁSIK user nevében: az isOnline()/onlineUserIds() a címzett
 * régiójának kapcsolatát is megkaphatja. A push-döntés ma nem ezeket hívja, hanem
 * a heartbeatActiveUserIds()-t (lásd App\Services\OfflinePushDispatcher).
 */
class PresenceService
{
    /**
     * A "{prefix}watchable:{user_id}" SET teljes újraírása egy körben: a
     * régi tartalom törlése, az új ID-k felvétele és a lejárat beállítása.
     * Üres ID-listánál a kulcs nem jön létre - a booker-node ezt "semmit
     * sem figyelhet"-ként értelmezi, ami matchek nélkül helyes. Az SADD
     * ezres darabokban fut: a Lua unpack() néhány ezer elemnél elfogy.
     *
     * KEYS[1] = a SET kulcsa; ARGV[1] = lejárat (mp), ARGV[2..] = ID-k.
     */
    private const string SYNC_WATCHABLE_SCRIPT = <<<'LUA'
        redis.call('DEL', KEYS[1])
        for i = 2, #ARGV, 1000 do
            redis.call('SADD', KEYS[1], unpack(ARGV, i, math.min(i + 999, #ARGV)))
        end
        if #ARGV > 1 then
            redis.call('EXPIRE', KEYS[1], ARGV[1])
        end
        return 0
        LUA;

    /**
     * Egy ID felvétele, de CSAK egy már létező SET-be: egy nem létezőt (a
     * user egy ideje nem kért realtime-tokent) nem hozunk létre lejárat
     * nélkül - azt a következő token-kiadás (syncWatchable()) úgyis a
     * teljes, friss listával építi fel.
     *
     * KEYS[1] = a SET kulcsa; ARGV[1] = a felveendő ID.
     */
    private const string ADD_IF_EXISTS_SCRIPT = <<<'LUA'
        if redis.call('EXISTS', KEYS[1]) == 1 then
            redis.call('SADD', KEYS[1], ARGV[1])
        end
        return 0
        LUA;

    /**
     * A heartbeat egyetlen atomi Redis-hívásban (EVAL): lejárt tagok
     * takarítása, "online volt-e már" (a ZADD ELŐTTI élő tagok száma), a
     * saját tag frissítése, és a kulcs lejáratának kitolása.
     *
     * A kulcs lejárata (PEXPIRE) a TTL-nél sosem rövidebb: a booker-node
     * ugyanebbe a kulcsba a saját, rövidebb TTL-ű tagjait írja (lásd
     * booker-node/src/presence/presenceService.js), ezért csak akkor
     * állítjuk, ha a meglévő lejárat korábbi a mi TTL-ünknél (PTTL -1 =
     * nincs lejárat, -2 = nincs kulcs) - egy rövidebb élettartamú írás így
     * nem vághatja le egy hosszabb élettartamú tag érvényességét. A lejárat
     * nélkül egy soha vissza nem térő user kulcsa örökre a Redisben maradna.
     *
     * KEYS[1] = a user "live" kulcsa; ARGV = most (ms), a tag lejárata (ms,
     * a score), a tag neve, a TTL (ms). Visszatérés: 1, ha a user már online
     * volt, egyébként 0.
     */
    private const string HEARTBEAT_SCRIPT = <<<'LUA'
        redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', ARGV[1])
        local wasOnline = redis.call('ZCARD', KEYS[1]) > 0
        redis.call('ZADD', KEYS[1], ARGV[2], ARGV[3])
        if redis.call('PTTL', KEYS[1]) < tonumber(ARGV[4]) then
            redis.call('PEXPIRE', KEYS[1], ARGV[4])
        end
        if wasOnline then
            return 1
        end
        return 0
        LUA;

    /**
     * "Élet jelet ad" a userhez - hívandó rendszeresen (lásd
     * PresenceController::heartbeat(), resources/js/app.js), amíg a user
     * bármelyik oldalon aktívan böngészi az oldalt.
     *
     * Csak akkor publikál "online" eseményt a presence:events csatornára
     * (amire a booker-node websocket-kliensei feliratkoznak), ha ez a
     * heartbeat egy VALÓDI offline->online váltás - ugyanaz a megkülönböztetés,
     * mint a booker-node saját markOnline() (első kapcsolat) vs. a
     * refreshAllActiveEntries() (csendes, publikálás nélküli frissítés)
     * között. E nélkül minden egyes heartbeat (90 másodpercenként, minden
     * aktív usernél) felesleges pub/sub üzenetet küldene minden csatlakozott
     * booker-node instance-nak.
     */
    public function heartbeat(int $userId, RealtimeClient $client = RealtimeClient::Web): void
    {
        $redis = $this->redis();
        $key = $this->liveKey($userId);
        $nowMs = (int) round(microtime(true) * 1000);
        $ttlMs = (int) config('presence.ttl_seconds') * 1000;

        $wasOnline = (int) $redis->eval(
            self::HEARTBEAT_SCRIPT,
            1,
            $key,
            $nowMs,
            $nowMs + $ttlMs,
            $client->heartbeatMember(),
            $ttlMs,
        ) === 1;

        if (! $wasOnline) {
            $redis->publish(config('presence.events_channel'), json_encode([
                'user_id' => $userId,
                'online' => true,
            ]));
        }
    }

    /**
     * Kinek van a megadott userek közül élő HTTP-heartbeatje az adott
     * kliens-osztályokban (a heartbeat() osztályonkénti állandó tagjának
     * lejárati score-ja a jövőben van). Ez a push-döntés "websocket nélküli,
     * pollozó kliens" ága: a websocketes kapcsolatot a PUBLISH fogadószáma
     * már lefedi, ezért a booker-node tagjait itt szándékosan nem nézzük (egy
     * app-socket nem nyomhatja el a webes push-t, és fordítva). Egyetlen
     * pipeline, felhasználónként és osztályonként egy ZSCORE.
     *
     * @param  list<int>  $userIds
     * @param  list<RealtimeClient>  $clients
     * @return array<string, list<int>> osztály értéke ('web'/'app') => az élő heartbeatű userek
     */
    public function heartbeatActiveUserIds(array $userIds, array $clients, ?string $connection = null): array
    {
        $active = [];

        foreach ($clients as $client) {
            $active[$client->value] = [];
        }

        if ($userIds === [] || $clients === []) {
            return $active;
        }

        $nowMs = (int) round(microtime(true) * 1000);

        $scores = Redis::connection($connection ?? config('presence.redis_connection'))->pipeline(function ($pipe) use ($userIds, $clients): void {
            foreach ($userIds as $userId) {
                foreach ($clients as $client) {
                    $pipe->zscore($this->liveKey($userId), $client->heartbeatMember());
                }
            }
        });

        $position = 0;

        foreach ($userIds as $userId) {
            foreach ($clients as $client) {
                $score = $scores[$position++];

                if (is_numeric($score) && (float) $score > $nowMs) {
                    $active[$client->value][] = $userId;
                }
            }
        }

        return $active;
    }

    /**
     * A booker-node csak azoknak a usereknek az online-státuszát engedi
     * figyelni, akik a figyelő "{prefix}watchable:{user_id}" SET-jében
     * vannak (booker-node presenceService.filterWatchable()) - ez a user
     * matchelt partnereinek listája. Enélkül bármely bejelentkezett kliens
     * bármely user online-státuszát figyelhette volna, egy letiltás után is.
     *
     * A realtime-token kiadásakor (ChatController::realtimeToken()) a teljes
     * listát újraírjuk, így a SET legfeljebb annyira lehet régi, mint a
     * MatchesService::getMatchedUserIds() cache-e (amit a match létrejötte
     * és megszűnése eldob). A lejárat config('presence.watchable_ttl_seconds')
     * - minden token-kiadás kitolja, egy elhagyott SET magától eltűnik.
     *
     * @param  iterable<int>  $matchedUserIds
     */
    public function syncWatchable(int $userId, iterable $matchedUserIds): void
    {
        $ids = array_map('strval', [...$matchedUserIds]);

        $this->redis()->eval(
            self::SYNC_WATCHABLE_SCRIPT,
            1,
            $this->watchableKey($userId),
            (int) config('presence.watchable_ttl_seconds'),
            ...$ids,
        );
    }

    /**
     * Új match után a két user azonnal figyelheti egymást, nem csak a
     * következő token-kiadástól - lásd ADD_IF_EXISTS_SCRIPT. A két
     * szkript egy pipeline-ban (egy Redis-kör).
     */
    public function grantMutualWatch(int $userId, int $otherUserId): void
    {
        $this->redis()->pipeline(function ($pipe) use ($userId, $otherUserId): void {
            $pipe->eval(self::ADD_IF_EXISTS_SCRIPT, [$this->watchableKey($userId), (string) $otherUserId], 1);
            $pipe->eval(self::ADD_IF_EXISTS_SCRIPT, [$this->watchableKey($otherUserId), (string) $userId], 1);
        });
    }

    /**
     * Unmatch vagy letiltás után a két user többé nem figyelheti egymást: az
     * új feliratkozásokat a SET-ből való törlés zárja ki, a booker-node-on
     * már élőket pedig a "watch_revoked" esemény szünteti meg (booker-node
     * wsServer.revokeWatchBetween()). Ugyanazon a presence-csatornán megy,
     * amire minden booker-node instance már fel van iratkozva.
     */
    public function revokeMutualWatch(int $userId, int $otherUserId): void
    {
        // A két törlés és az esemény egy pipeline-ban (egy Redis-kör); a
        // sorrend megmarad, a PUBLISH a SET-ek frissítése után megy ki.
        $this->redis()->pipeline(function ($pipe) use ($userId, $otherUserId): void {
            $pipe->srem($this->watchableKey($userId), (string) $otherUserId);
            $pipe->srem($this->watchableKey($otherUserId), (string) $userId);
            $pipe->publish(config('presence.events_channel'), json_encode([
                'type' => 'watch_revoked',
                'user_ids' => [$userId, $otherUserId],
            ]));
        });
    }

    /**
     * Online-e a user: van-e még le nem járt tag a "live" sorted setjében
     * (egy booker-node példány websocketje vagy a Laravel HTTP-heartbeatje) -
     * ugyanaz a ZCOUNT, mint a booker-node isOnline()-ja. A $connection a
     * címzett régiójának pub/sub kapcsolata (App\Support\RegionalRedis), ha
     * nem a saját régiónkban él.
     */
    public function isOnline(int $userId, ?string $connection = null): bool
    {
        return $this->onlineUserIds([$userId], $connection) !== [];
    }

    /**
     * Az online userek a megadottak közül, egyetlen pipeline-ban (userenként
     * egy ZCOUNT) - lásd isOnline().
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    public function onlineUserIds(array $userIds, ?string $connection = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $nowMs = (int) round(microtime(true) * 1000);

        $counts = Redis::connection($connection ?? config('presence.redis_connection'))->pipeline(function ($pipe) use ($userIds, $nowMs): void {
            foreach ($userIds as $userId) {
                $pipe->zcount($this->liveKey($userId), '('.$nowMs, '+inf');
            }
        });

        return array_values(array_filter($userIds, fn (int $userId, int $index) => (int) $counts[$index] > 0, ARRAY_FILTER_USE_BOTH));
    }

    private function liveKey(int $userId): string
    {
        return config('presence.key_prefix').'live:'.$userId;
    }

    private function watchableKey(int $userId): string
    {
        return config('presence.key_prefix').'watchable:'.$userId;
    }

    private function redis(): Connection
    {
        return Redis::connection(config('presence.redis_connection'));
    }
}
