<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Contracts\HostResolver;

/**
 * A rendszer DNS-feloldója (dns_get_record), A és AAAA rekordokra.
 */
class SystemHostResolver implements HostResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if ($records === false) {
            return [];
        }

        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address) && $address !== '') {
                $addresses[] = $address;
            }
        }

        return array_values(array_unique($addresses));
    }
}
