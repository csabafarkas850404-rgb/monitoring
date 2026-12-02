<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Külső API (Stripe/Billingo) admin napló
    |--------------------------------------------------------------------------
    |
    | A Stripe (kimenő API-hívások ÉS bejövő webhookok) és a Billingo (kimenő
    | API-hívások) forgalmának naplója - lásd App\Support\ExternalApiLog.
    | Minden környezetben aktív (élesben is), kivéve a teszt-futásokat. A
    | napló a DynamoDB "external_api_logs" táblájába kerül
    | (App\Support\ExternalApiLog\ExternalApiLogStorage, tábla: php artisan
    | dynamodb:create-external-api-logs-table).
    |
    | 'retention_days': ennyi napig őrizzük a bejegyzéseket (alapból 7,
    | EXTERNAL_API_LOG_RETENTION_DAYS). A DynamoDB TTL minden új elemre ebből
    | számolódik, a lista pedig ennél régebbi bejegyzést nem mutat - a
    | módosítás tehát az ÚJ bejegyzésektől érvényes (a már mentettek a mentés
    | pillanatában kapott lejáratot tartják).
    |
    | A hívások személyes adatot (számlázási név, cím, e-mail) is
    | tartalmaznak, ezért ne állítsd hosszabbra a szükségesnél; a hitelesítő
    | header-ek mindig kitakarva kerülnek a naplóba.
    */
    'enabled' => env('EXTERNAL_API_LOG_ENABLED', true),

    'per_page' => 15,
    'retention_days' => (int) env('EXTERNAL_API_LOG_RETENTION_DAYS', 7),
];
