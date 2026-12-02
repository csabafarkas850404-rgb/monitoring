<?php

/*
|--------------------------------------------------------------------------
| GDPR adatexport (15., 20. cikk) - aszinkron fájlgenerálás
|--------------------------------------------------------------------------
|
| Lásd App\Services\AccountExportRequestService, App\Jobs\GenerateAccountExportJob
| és App\Console\Commands\PruneAccountExportsCommand. A fájl a user régiójában,
| a `disk` privát S3 diszkjén él (`account-exports/{user_id}/...`).
*/

return [
    'disk' => env('ACCOUNT_EXPORT_DISK', 's3_exports'),

    // Ennyi napig tölthető le a kész fájl, utána a prune parancs törli (az S3 lifecycle
    // szabály ennél 7 nappal később takarít - booker-infra account_export_retention_days).
    'retention_days' => (int) env('ACCOUNT_EXPORT_RETENTION_DAYS', 7),

    // A job timeoutja másodpercben. Kisebb kell legyen a queue retry_after / SQS visibility
    // timeoutnál (config/queue.php), különben egy második worker is elkezdené a jobot.
    'timeout' => (int) env('ACCOUNT_EXPORT_JOB_TIMEOUT', 120),
    'tries' => (int) env('ACCOUNT_EXPORT_JOB_TRIES', 3),
    // Másodpercek a próbálkozások között.
    'backoff' => [60, 300],

    // Egy DynamoDB-lekérdezés ennyi üzenetet olvas egyszerre (a memóriahasználat felső korlátja).
    'message_page_size' => (int) env('ACCOUNT_EXPORT_MESSAGE_PAGE_SIZE', 500),

    // Ennyi perc után a függő/futó exportot elakadtnak tekintjük (elveszett job), és a user újra kérhet.
    'stale_after_minutes' => (int) env('ACCOUNT_EXPORT_STALE_AFTER_MINUTES', 60),
];
