<?php

namespace Tests\Support\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;

/**
 * Hálózat nélküli feloldó a tesztekhez: a megadott hostokhoz a megadott
 * címeket adja vissza, minden mást fel nem oldhatónak (üres lista) tekint.
 */
class FakeHostResolver implements HostResolver
{
    /**
     * @param  array<string, list<string>>  $records
     */
    public function __construct(private array $records = []) {}

    /**
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        return $this->records[$host] ?? [];
    }
}
