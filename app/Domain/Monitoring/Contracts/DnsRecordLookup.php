<?php

namespace App\Domain\Monitoring\Contracts;

use App\Domain\Monitoring\Support\SystemDnsRecordLookup;
use Illuminate\Container\Attributes\Bind;

/**
 * DNS-rekordok lekérdezése (A, AAAA, MX, NS). Külön interfész a hálózat
 * nélküli tesztekhez.
 */
#[Bind(SystemDnsRecordLookup::class)]
interface DnsRecordLookup
{
    /**
     * A rekordok értékei, rendezve és egyedivé téve.
     *
     * @param  'A'|'AAAA'|'MX'|'NS'  $type
     * @return list<string>
     */
    public function lookup(string $host, string $type): array;
}
