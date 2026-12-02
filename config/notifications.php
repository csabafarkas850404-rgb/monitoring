<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Értesítés-előzmény élettartam (TTL)
    |--------------------------------------------------------------------------
    |
    | Ennyi napig maradnak meg az értesítések a DynamoDB "notifications"
    | táblájában, utána a natív DynamoDB TTL automatikusan (ingyenesen,
    | takarító job nélkül) törli őket.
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
    | (egy újraszámolás közben érkező új értesítés) elavulását korlátozza.
    */

    'unread_count_cache_seconds' => (int) env('NOTIFICATIONS_UNREAD_COUNT_CACHE_SECONDS', 600),

];
