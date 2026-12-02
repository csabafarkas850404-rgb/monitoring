<?php

namespace App\Support\SqlCacheAdminLog;

/**
 * Egy kérés mentett SQL/cache naplóbejegyzése (egy JSON fájl, lásd
 * SqlCacheLogStorage).
 */
final readonly class SqlCacheRequestLogContext
{
    /**
     * @param  QueryLogEntry[]  $queries
     * @param  CacheLogEntry[]  $cacheOperations
     */
    public function __construct(
        public string $traceId,
        public string $method,
        public string $uri,
        public ?string $actionName,
        public float $startTime,
        public float $durationMs,
        public array $queries = [],
        public array $cacheOperations = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'trace_id' => $this->traceId,
            'method' => $this->method,
            'uri' => $this->uri,
            'action_name' => $this->actionName,
            'start_time' => $this->startTime,
            'duration_ms' => $this->durationMs,
            'queries' => array_map(fn (QueryLogEntry $q) => $q->toArray(), $this->queries),
            'cache_operations' => array_map(fn (CacheLogEntry $c) => $c->toArray(), $this->cacheOperations),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['trace_id'],
            $data['method'],
            $data['uri'],
            $data['action_name'],
            $data['start_time'],
            $data['duration_ms'],
            array_map(fn (array $q) => QueryLogEntry::fromArray($q), $data['queries'] ?? []),
            array_map(fn (array $c) => CacheLogEntry::fromArray($c), $data['cache_operations'] ?? []),
        );
    }

    /**
     * A kéréshez tartozó lekérdezések ÖSSZES, egyedi DB-kapcsolat-neve (pl.
     * "mysql", "locations") - a db-log lista ezzel mutat egy gyors
     * badge-sort soronként, hogy egy nem-alapértelmezett kapcsolaton (pl.
     * Postgres) futó lekérdezés ne csak a részletes nézetben derüljön ki.
     *
     * @return string[]
     */
    public function distinctConnections(): array
    {
        return array_values(array_unique(array_map(
            fn (QueryLogEntry $q) => $q->connectionName,
            $this->queries
        )));
    }
}
