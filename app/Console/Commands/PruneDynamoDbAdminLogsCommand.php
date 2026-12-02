<?php

namespace App\Console\Commands;

use App\Support\DynamoDbAdminLog\DynamoDbLogStorage;
use Illuminate\Console\Command;

/**
 * A sql-cache-admin-log:prune-logs mintájára (lásd
 * App\Console\Commands\PruneSqlCacheAdminLogsCommand) -
 * a TrackDynamoDbRequestLifecycle middleware TTL nélkül ír, enélkül a
 * storage/dynamodb-admin-log/ könyvtár korlátlanul nőne.
 */
class PruneDynamoDbAdminLogsCommand extends Command
{
    protected $signature = 'dynamodb-admin-log:prune-logs
        {--days= : Ennél régebbi bejegyzések törlése (alapértelmezett: config("dynamodb-admin-log.retention_days"))}';

    protected $description = 'Törli a DynamoDB admin napló N napnál régebbi bejegyzéseit.';

    public function handle(DynamoDbLogStorage $storage): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('dynamodb-admin-log.retention_days', 7);

        $deleted = $storage->prune($days);

        $this->info("{$deleted} db, {$days} napnál régebbi DynamoDB admin naplóbejegyzés törölve.");

        return self::SUCCESS;
    }
}
