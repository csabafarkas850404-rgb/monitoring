<?php

namespace App\Support\DynamoDbAdminLog;

final readonly class DynamoDbOperationLogEntry
{
    public function __construct(
        public string $operation,
        public ?string $table,
        public array $params,
        public ?array $resultMeta,
        public float $timeMs,
        public float $timestamp,
        public ?string $error = null,
    ) {}

    public function toArray(): array
    {
        return [
            'operation' => $this->operation,
            'table' => $this->table,
            'params' => $this->params,
            'result_meta' => $this->resultMeta,
            'time_ms' => $this->timeMs,
            'timestamp' => $this->timestamp,
            'error' => $this->error,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['operation'],
            $data['table'] ?? null,
            $data['params'] ?? [],
            $data['result_meta'] ?? null,
            $data['time_ms'],
            $data['timestamp'],
            $data['error'] ?? null,
        );
    }
}
