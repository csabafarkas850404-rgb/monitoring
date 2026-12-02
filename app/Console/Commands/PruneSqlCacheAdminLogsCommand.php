<?php

namespace App\Console\Commands;

use App\Support\SqlCacheAdminLog\SqlCacheLogStorage;
use Illuminate\Console\Command;

/**
 * A TrackSqlCacheRequestLifecycle middleware minden kérésnél ír egy JSON
 * fájlt TTL nélkül - enélkül a storage/sql-cache-admin-log/ könyvtár
 * korlátlanul nőne. Naponta fut (routes/console.php).
 */
class PruneSqlCacheAdminLogsCommand extends Command
{
    protected $signature = 'sql-cache-admin-log:prune-logs
        {--days= : Ennél régebbi bejegyzések törlése (alapértelmezett: config("sql-cache-admin-log.retention_days"))}';

    protected $description = 'Törli az SQL/cache admin napló N napnál régebbi bejegyzéseit.';

    public function handle(SqlCacheLogStorage $storage): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('sql-cache-admin-log.retention_days', 7);

        $deleted = $storage->prune($days);

        $this->info("{$deleted} db, {$days} napnál régebbi SQL/cache admin naplóbejegyzés törölve.");

        return self::SUCCESS;
    }
}
