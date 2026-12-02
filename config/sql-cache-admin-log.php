<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SQL/cache admin napló (kérésenkénti profiler)
    |--------------------------------------------------------------------------
    |
    | A kérésenkénti gyűjtés (SQL-lekérdezések és cache-műveletek, lásd
    | App\Providers\SqlCacheAdminLogServiceProvider) kapcsolója - az admin
    | felület (db-log, cache-log) ettől függetlenül mindig elérhető. Alapból
    | ugyanott aktív, ahol a gyűjtött adatot mentő TrackSqlCacheRequestLifecycle
    | middleware be van kötve (bootstrap/app.php: minden nem-production
    | környezet): élesben, ahol a middleware nem fut, minden lekérdezés/cache-
    | művelet feleslegesen gyűlne a memóriában.
    */
    'enabled' => env('SQL_CACHE_ADMIN_LOG_ENABLED', ! str_contains((string) env('APP_ENV', ''), 'prod')),
    'storage_path' => storage_path('sql-cache-admin-log'),
    'per_page' => 15,

    /*
    |--------------------------------------------------------------------------
    | Naplófájlok megőrzési ideje (sql-cache-admin-log:prune-logs parancs)
    |--------------------------------------------------------------------------
    |
    | A TrackSqlCacheRequestLifecycle minden kérésnél egy JSON fájlt ír a
    | storage_path()-ba, TTL nélkül - az itt megadott napnál régebbi fájlokat
    | egy naponta ütemezett artisan parancs törli (routes/console.php).
    */
    'retention_days' => (int) env('SQL_CACHE_ADMIN_LOG_RETENTION_DAYS', 7),
];
