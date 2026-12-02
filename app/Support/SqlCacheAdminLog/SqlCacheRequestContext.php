<?php

namespace App\Support\SqlCacheAdminLog;

use Illuminate\Support\Str;

/**
 * Egy kérésen belül felgyülemlő SQL-lekérdezések és cache-műveletek (az
 * App\Providers\SqlCacheAdminLogServiceProvider eseményfigyelői töltik),
 * valamint a kérés trace ID-je és kezdési ideje - utóbbiakat a
 * DynamoDB és a külső API napló is átveszi (lásd
 * App\Http\Middleware\TrackDynamoDbRequestLifecycle), hogy ugyanaz a kérés
 * mindhárom naplóban ugyanazt a trace ID-t kapja.
 *
 * Singleton: a kérés élettartama alatt él. A mentést a
 * TrackSqlCacheRequestLifecycle middleware terminate()-je végzi.
 */
final class SqlCacheRequestContext
{
    private string $traceId;

    private float $startTime;

    /** @var QueryLogEntry[] */
    private array $queries = [];

    /** @var CacheLogEntry[] */
    private array $cacheOperations = [];

    public function __construct()
    {
        $this->traceId = Str::uuid()->toString();
        $this->startTime = microtime(true);
    }

    public function getTraceId(): string
    {
        return $this->traceId;
    }

    public function getStartTime(): float
    {
        return $this->startTime;
    }

    public function addQuery(QueryLogEntry $entry): void
    {
        $this->queries[] = $entry;
    }

    public function addCacheOperation(CacheLogEntry $entry): void
    {
        $this->cacheOperations[] = $entry;
    }

    /** @return QueryLogEntry[] */
    public function getQueries(): array
    {
        return $this->queries;
    }

    /** @return CacheLogEntry[] */
    public function getCacheOperations(): array
    {
        return $this->cacheOperations;
    }
}
