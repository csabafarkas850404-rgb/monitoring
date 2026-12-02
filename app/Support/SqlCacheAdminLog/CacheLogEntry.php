<?php

namespace App\Support\SqlCacheAdminLog;

use App\Enums\CacheLogAction;

/**
 * Egy kérés közben végzett cache-művelet (lásd SqlCacheRequestContext).
 */
final readonly class CacheLogEntry
{
    /**
     * @param  array<int, string>  $tags
     */
    public function __construct(
        public CacheLogAction $action,
        public string $key,
        public array $tags,
        public float $timestamp,
    ) {}

    /**
     * @return array{action: string, key: string, tags: array<int, string>, timestamp: float}
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action->value,
            'key' => $this->key,
            'tags' => $this->tags,
            'timestamp' => $this->timestamp,
        ];
    }

    /**
     * @param  array{action: string, key: string, tags?: array<int, string>, timestamp: float}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            CacheLogAction::from($data['action']),
            $data['key'],
            $data['tags'] ?? [],
            $data['timestamp'],
        );
    }
}
