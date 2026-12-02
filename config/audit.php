<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Audit-archívum (S3) megőrzési ideje
    |--------------------------------------------------------------------------
    |
    | Hány napig maradjanak meg az audit-események az S3 archívumban (lásd
    | App\Jobs\RecordHybridAuditLogJob / App\Console\Commands\FlushAuditLogsToS3Command).
    | A DynamoDB "hot" másolat magától törlődik 30 nap után (natív TTL,
    | lásd App\Console\Commands\DynamoDbCreateAuditLogsTable) - ez itt a
    | HOSSZÚ TÁVÚ archívumra vonatkozik, aminek eddig NEM volt automatikus
    | törlése.
    |
    | Alapból 365 nap: egy év elég a biztonsági események (belépések,
    | admin-műveletek) és a vitatott ügyek (pl. bankkártya-vitatás, ami a
    | terhelés után akár hónapokkal később nyílik) kivizsgálására, a
    | számviteli megőrzés pedig a számlákra (invoices, Billingo) vonatkozik,
    | nem erre a naplóra. Az üres string és a 0 (a booker-infra
    | audit_s3_retention_days és a booker-commands task definition
    | alapértéke) NEM kapcsolja ki a törlést, hanem az alapértéket adja:
    | korábban kikapcsolt volt, és az archívum korlátlanul nőtt.
    */
    's3_retention_days' => (int) env('AUDIT_S3_RETENTION_DAYS') > 0 ? (int) env('AUDIT_S3_RETENTION_DAYS') : 365,

    /*
    |--------------------------------------------------------------------------
    | DynamoDB "hot" audit-másolat TTL-je (napokban)
    |--------------------------------------------------------------------------
    |
    | A RecordHybridAuditLogJob ennyi nappal a létrehozás után lejáró 'ttl'
    | attribútumot ír minden audit_logs tételre (a tábla natív TTL-je ezt
    | törli). Ugyanezt az értéket használja az admin napi statisztika oldal is
    | annak jelzésére, hogy egy nap már kívül esik a DynamoDB-s ablakon. Csak az
    | ÚJ tételeket érinti: a már kiírt tételek a régi TTL szerint járnak le.
    */
    'dynamodb_ttl_days' => max(1, (int) env('AUDIT_DYNAMODB_TTL_DAYS', 30)),

    /*
    |--------------------------------------------------------------------------
    | S3-puffer (Redis lista) riasztási küszöbe
    |--------------------------------------------------------------------------
    |
    | A RecordHybridAuditLogJob a Redis "audit_logs:s3_buffer" listába pufferel,
    | amit az audit-logs:flush-s3 ürít 5 percenként. Ha a flush után is ennél
    | több elem marad benne (a kiírás tartósan hibázik), a parancs óránként
    | egyszer hibát jelent, mert a lista korlátlanul nő a Redis memóriájában.
    | Az üzemeltetési napi összefoglaló is mutatja az aktuális hosszt. 0 = nincs riasztás.
    */
    's3_buffer_alert_length' => (int) env('AUDIT_S3_BUFFER_ALERT_LENGTH', 5000),
];
