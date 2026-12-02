<?php

namespace App\Support\ExternalApiLog;

/**
 * Egy HTTP kéréshez VAGY egy queue jobhoz tartozó, összegyűlt külső API
 * forgalom - lásd App\Support\DynamoDbAdminLog\DynamoDbRequestLogContext
 * ugyanezt a mintát. Job-kontextusban a "method" mező "JOB", a "uri" a job
 * osztálynevét hordozza - lásd App\Providers\ExternalApiLogServiceProvider
 * Queue::after()/Queue::failing() bekötését -, hogy a lista nézet ugyanazt a
 * táblastruktúrát (metódus-badge + URI) tudja mindkét esetre használni.
 */
final readonly class ExternalApiRequestLogContext
{
    /**
     * @param  ExternalApiLogEntry[]  $entries
     * @param  int  $entriesOmitted  a mentéskor a darabszám-korlát miatt kihagyott hívások száma (lásd ExternalApiLogStorage::MAX_ENTRIES)
     */
    public function __construct(
        public string $traceId,
        public string $method,
        public string $uri,
        public ?string $actionName,
        public float $startTime,
        public float $durationMs,
        public array $entries = [],
        public int $entriesOmitted = 0,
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
            'entries' => array_map(fn (ExternalApiLogEntry $e) => $e->toArray(), $this->entries),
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
            array_map(fn (array $e) => ExternalApiLogEntry::fromArray($e), $data['entries'] ?? []),
        );
    }
}
