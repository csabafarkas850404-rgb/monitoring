<?php

namespace App\Support\DynamoDbAdminLog;

final readonly class DynamoDbRequestLogContext
{
    /** @param DynamoDbOperationLogEntry[] $operations */
    public function __construct(
        public string $traceId,
        public string $method,
        public string $uri,
        public ?string $actionName,
        public float $startTime,
        public float $durationMs,
        public array $operations = [],
    ) {}

    public function toArray(): array
    {
        return [
            'trace_id' => $this->traceId,
            'method' => $this->method,
            'uri' => $this->uri,
            'action_name' => $this->actionName,
            'start_time' => $this->startTime,
            'duration_ms' => $this->durationMs,
            'operations' => array_map(fn (DynamoDbOperationLogEntry $o) => $o->toArray(), $this->operations),
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['trace_id'],
            $data['method'],
            $data['uri'],
            $data['action_name'],
            $data['start_time'],
            $data['duration_ms'],
            array_map(fn (array $o) => DynamoDbOperationLogEntry::fromArray($o), $data['operations'] ?? []),
        );
    }
}
