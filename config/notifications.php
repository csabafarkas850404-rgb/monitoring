<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Értesítés-előzmény élettartam (TTL)
    |--------------------------------------------------------------------------
    |
    | Ennyi napig maradnak meg az értesítések a DynamoDB "notifications"
    | táblájában, utána a natív DynamoDB TTL automatikusan (ingyenesen,
    | takarító job nélkül) törli őket - ugyanaz a minta, mint a chat
    | "messages" táblájánál (lásd config/chat.php), csak jóval hosszabb
    | TTL-lel, mert ezeknek (ellentétben az 1 órás chat-üzenetekkel) tényleg
    | érdemi "előzmény" jellegük van.
    */

    'ttl_days' => (int) env('NOTIFICATIONS_TTL_DAYS', 180),

    /*
    |--------------------------------------------------------------------------
    | Egy admin "mindenkinek" küldés hány usert dolgoz fel egy job-futásban
    |--------------------------------------------------------------------------
    |
    | App\Jobs\BroadcastNotificationJob (self-dispatching chunkolt job minta)
    | ennyi felhasználót dolgoz fel EGY futásban, mielőtt a következő lapot
    | eldiszpécselné - lásd a job docblockját.
    */

    'broadcast_chunk_size' => (int) env('NOTIFICATIONS_BROADCAST_CHUNK_SIZE', 200),

    /*
    |--------------------------------------------------------------------------
    | Olvasatlan értesítésszám cache TTL
    |--------------------------------------------------------------------------
    |
    | UserNotificationService::getUnreadCount() (harang-badge) ennyi
    | másodpercre kerül újra Redisbe mentésre, miután a DynamoDB partíció
    | mérete alapján újraszámoltuk. Minden változás (új értesítés, olvasás)
    | azonnal eldobja/frissíti, ezért ez csak a ritka versenyhelyzetek
    | (egy újraszámolás közben érkező új értesítés) elavulását korlátozza -
    | nem kell olyan rövidnek lennie, mint a chat-é (ott a lejáró, 1 órás
    | üzenetek miatt rövid, lásd config/chat.php).
    */

    'unread_count_cache_seconds' => (int) env('NOTIFICATIONS_UNREAD_COUNT_CACHE_SECONDS', 600),

    /*
    |--------------------------------------------------------------------------
    | Redis pub/sub csatorna prefix
    |--------------------------------------------------------------------------
    |
    | Új értesítés érkezésekor erre a csatornára (prefix + címzett user id)
    | publikálunk egy eseményt, amit a booker-node real-time réteg figyel
    | (websocket push, ha a user épp csatlakozva van) - ugyanaz a minta, mint
    | a chat "notify_channel_prefix"-e (lásd config/chat.php), csak külön
    | csatorna-névtérrel, hogy a booker-node oldalon a két esemény-fajta
    | (chat üzenet / admin/rendszer-értesítés) élesen elkülönüljön.
    */

    'notify_channel_prefix' => env('NOTIFICATIONS_NOTIFY_CHANNEL_PREFIX', 'notify:user:'),

];
