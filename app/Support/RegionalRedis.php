<?php

namespace App\Support;

use App\Models\UserRegion;

/**
 * Melyik Laravel Redis connection-t kell használni ahhoz, hogy egy MÁSIK
 * usernek (pl. egy chat-üzenet vagy értesítés címzettjének, nem a kérést
 * kiszolgált usernek) ténylegesen a saját régiójába írjunk - a címzett
 * real-time rétege (websocket) és badge-számlálója abban a datacenterben
 * él, ahol épp tartózkodik (App\Models\UserRegion). Lásd config/region-guard.php
 * "redis_connections" és /admin/docs/databases 5.2 pont.
 *
 * Közös helper, hogy a App\Services\ChatService és a
 * App\Services\UserNotificationService ugyanazzal a szabállyal routoljon.
 */
class RegionalRedis
{
    /**
     * Ha a region-guard nincs konfigurálva, vagy a célzott user régiója
     * ismeretlen/megegyezik a sajátunkkal, a $purpose szerinti helyi
     * kapcsolatnév ("default"/"pubsub") jön vissza - single-region env-ben
     * (pl. lokálban) ez így teljesen no-op.
     *
     * @param  'default'|'pubsub'  $purpose
     */
    public static function connectionFor(int $userId, string $purpose): string
    {
        return self::connectionForRegion(self::regionFor($userId), $purpose);
    }

    /**
     * A user régiókódja, ha a region-guard konfigurálva van - különben null
     * (single-region: minden user "helyi"). Akkor kell külön, ha ugyanarra a
     * userre több célú kapcsolat is kell (pl. App\Services\OfflinePushDispatcher:
     * presence a "pubsub", a régióközi push-kérés a "default" kapcsolaton),
     * és a UserRegion-t csak egyszer akarjuk kiolvasni.
     */
    public static function regionFor(int $userId): ?string
    {
        return config('region-guard.region') ? UserRegion::cached($userId)?->region_code : null;
    }

    /**
     * Mint a connectionFor(), ha a címzett régiója már ismert - pl. sok
     * címzettnél egyetlen UserRegion::cachedMany() hívásból, címzettenkénti
     * cache-olvasás helyett.
     *
     * @param  'default'|'pubsub'  $purpose
     */
    public static function connectionForRegion(?string $targetRegion, string $purpose): string
    {
        if (! $targetRegion || $targetRegion === config('region-guard.region')) {
            return $purpose;
        }

        return config("region-guard.redis_connections.{$targetRegion}.{$purpose}", $purpose);
    }
}
