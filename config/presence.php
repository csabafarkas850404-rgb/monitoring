<?php

/**
 * A booker-node websocket-alapú presence-rendszerének (lásd
 * booker-node/docs/PRESENCE.md) Redis-adatmodellje - ezek az értékek a
 * booker-node .env-jével (PRESENCE_*) KELL, hogy megegyezzenek, mert a
 * Laravel oldali sitewide heartbeat (App\Services\PresenceService,
 * App\Http\Controllers\PresenceController) UGYANABBA a
 * "{key_prefix}live:{user_id}" Redis SORTED SET-be ír, amit a booker-node
 * websocket-kapcsolatai is használnak - két külön repó, KÖZÖS Redis-
 * kulcsformátum, a config itt csak a "szerződés" Laravel-oldali fele.
 *
 * Miért kell egyáltalán ez a Laravel-oldali heartbeat, ha a presence-t már
 * a booker-node websocket kezeli? Az online-státusz korábban KIZÁRÓLAG addig
 * élt, amíg a /chat oldal websocket-kapcsolata nyitva volt - más oldalon
 * (pl. /discover, /profile) böngésző userek offline-nak látszottak, hiába
 * aktívak. Ez a heartbeat ugyanabba a Redis-modellbe ír be egy plusz,
 * mindig-létező "tagot" a userhez, amíg bármelyik oldalon nyitva tartja a
 * böngészőt - a booker-node isOnline()/getOnlineMap() ezt automatikusan,
 * kód nélkül veszi figyelembe (a sorted set üres/nem-üres állapota dönt).
 */
return [
    // Lásd config/database.php 'pubsub' kapcsolat docblockja - prefix
    // nélküli, hogy a kulcsnév PONTOSAN a booker-node "presence:live:{id}"
    // formátumát adja, ne a Laravel REDIS_PREFIX-szel megtoldva.
    'redis_connection' => 'pubsub',

    'key_prefix' => env('PRESENCE_KEY_PREFIX', 'presence:'),
    'ttl_seconds' => (int) env('PRESENCE_TTL_SECONDS', 180),
    'events_channel' => env('PRESENCE_EVENTS_CHANNEL', 'presence:events'),

    // A Laravel heartbeat saját, ÁLLANDÓ tagja a "{key_prefix}live:{user_id}"
    // sorted setben - szándékosan más, mint a booker-node saját, processenként
    // generált instanceId-je (lásd booker-node/src/config/instanceId.js):
    // a Laravel kérésenként fut (stateless), nincs folyamatos "kapcsolat-
    // élettartam", amit egyedi instance-ként kellene azonosítani - egyetlen
    // állandó tag elég, a ZADD idempotens ugyanarra a tagra.
    'heartbeat_member' => 'laravel-heartbeat',

    // A natív app HTTP-heartbeatjének saját tagja (App\Http\Controllers\Api\
    // PresenceController): külön a webestől, hogy a push-döntés osztályonként
    // (web/app) tudja, kinek van websocket nélkül is élő kliense - lásd
    // App\Support\RealtimeClient és App\Services\OfflinePushDispatcher.
    'heartbeat_member_app' => 'laravel-heartbeat-app',

    // A "{key_prefix}watchable:{user_id}" SET (a figyelhető matchelt
    // partnerek, lásd App\Services\PresenceService::syncWatchable())
    // lejárata - minden realtime-token kiadás kitolja, egy elhagyott SET
    // ennyi idő után magától eltűnik a Redisből.
    'watchable_ttl_seconds' => (int) env('PRESENCE_WATCHABLE_TTL_SECONDS', 86400),
];
