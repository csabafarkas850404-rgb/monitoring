<?php

namespace App\Support\DynamoDbAdminLog;

/**
 * Egy kérésen belül felgyülemlő DynamoDB-műveletek - az App\Support\
 * SqlCacheAdminLog\SqlCacheRequestContext-jének (SQL/cache naplózás) mintájára,
 * de DynamoDB-hez. Request-singletonként kötve (lásd
 * App\Providers\DynamoDbAdminLogServiceProvider).
 *
 * Szándékosan nincs saját trace ID/start time - a mentéskor (App\Http\
 * Middleware\TrackDynamoDbRequestLifecycle) a SqlCacheRequestContext-et
 * használjuk, hogy ugyanaz a kérés mindkét naplóban ugyanazt a trace ID-t
 * kapja (lásd App\Http\Controllers\Admin\AdminRequestLogController).
 */
final class DynamoDbRequestContext
{
    private array $operations = [];

    public function addOperation(DynamoDbOperationLogEntry $entry): void
    {
        $this->operations[] = $entry;
    }

    /** @return DynamoDbOperationLogEntry[] */
    public function getOperations(): array
    {
        return $this->operations;
    }
}
