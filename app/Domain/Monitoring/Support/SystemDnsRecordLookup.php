<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Contracts\DnsRecordLookup;

class SystemDnsRecordLookup implements DnsRecordLookup
{
    /**
     * @return list<string>
     */
    public function lookup(string $host, string $type): array
    {
        $constant = match ($type) {
            'A' => DNS_A,
            'AAAA' => DNS_AAAA,
            'MX' => DNS_MX,
            'NS' => DNS_NS,
        };

        $records = @dns_get_record($host, $constant);
        if ($records === false) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            $value = $record['ip'] ?? $record['ipv6'] ?? $record['target'] ?? null;
            if (is_string($value) && $value !== '') {
                $values[] = strtolower($value);
            }
        }

        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }
}
