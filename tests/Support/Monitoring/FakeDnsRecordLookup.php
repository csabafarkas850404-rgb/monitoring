<?php

namespace Tests\Support\Monitoring;

use App\Domain\Monitoring\Contracts\DnsRecordLookup;

/**
 * Hálózat nélküli DNS-lekérdezés a tesztekhez: host és típus szerinti rekordok.
 */
class FakeDnsRecordLookup implements DnsRecordLookup
{
    /**
     * @param  array<string, array<string, list<string>>>  $records  host => típus => értékek
     */
    public function __construct(public array $records = []) {}

    /**
     * @return list<string>
     */
    public function lookup(string $host, string $type): array
    {
        return $this->records[$host][$type] ?? [];
    }
}
