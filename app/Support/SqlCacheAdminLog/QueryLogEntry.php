<?php

namespace App\Support\SqlCacheAdminLog;

/**
 * Egy kérés közben lefutott SQL-lekérdezés (lásd SqlCacheRequestContext).
 */
final readonly class QueryLogEntry
{
    /**
     * @param  array<int|string, mixed>  $bindings
     */
    public function __construct(
        public string $sql,
        public array $bindings,
        public float $timeMs,
        public float $timestamp,
        public string $connectionName = 'unknown',
    ) {}

    /**
     * @return array{sql: string, bindings: array<int|string, mixed>, time_ms: float, timestamp: float, connection: string}
     */
    public function toArray(): array
    {
        return [
            'sql' => $this->sql,
            'bindings' => $this->bindings,
            'time_ms' => $this->timeMs,
            'timestamp' => $this->timestamp,
            'connection' => $this->connectionName,
        ];
    }

    /**
     * @param  array{sql: string, bindings: array<int|string, mixed>, time_ms: float, timestamp: float, connection?: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['sql'],
            $data['bindings'],
            $data['time_ms'],
            $data['timestamp'],
            $data['connection'] ?? 'unknown',
        );
    }
}
