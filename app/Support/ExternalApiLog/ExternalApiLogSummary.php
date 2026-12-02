<?php

namespace App\Support\ExternalApiLog;

/**
 * Egy kérés/job/parancs naplójának összefoglalója a lista-nézethez - a
 * kérés-összefoglaló elemből (lásd App\Models\DynamoExternalApiLog)
 * olvasva, a hívások (header-ek/body-k) betöltése nélkül.
 */
final readonly class ExternalApiLogSummary
{
    /** @param list<string> $services */
    public function __construct(
        public string $traceId,
        public string $method,
        public string $uri,
        public ?string $actionName,
        public float $startTime,
        public float $durationMs,
        public array $services,
        public bool $hasError,
        public int $callCount,
    ) {}
}
