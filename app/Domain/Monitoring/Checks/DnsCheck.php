<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Contracts\DnsRecordLookup;
use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Support\Facades\Cache;

/**
 * DNS-ellenőrzés: a host feloldódik-e (A/AAAA), és megváltoztak-e a rekordok
 * (A, AAAA, MX, NS) az előző futás óta. A változás nem hiba, csak jelzés
 * (details.changed); az előző állapot ujjlenyomatát a cache őrzi.
 */
class DnsCheck implements Check
{
    private const int SNAPSHOT_TTL_DAYS = 35;

    public function __construct(private readonly DnsRecordLookup $lookup) {}

    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->targetHost() !== null;
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        $host = (string) $monitor->targetHost();

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return CheckOutcome::passed(null, null, ['skipped' => 'ip_address']);
        }

        $records = [];
        foreach (['A', 'AAAA', 'MX', 'NS'] as $type) {
            $records[$type] = $this->lookup->lookup($host, $type);
        }

        $details = ['records' => $records];

        if ($records['A'] === [] && $records['AAAA'] === []) {
            return CheckOutcome::failed('dns_unresolvable', null, null, $details);
        }

        $key = "monitoring:dns:{$monitor->id}";
        $fingerprint = sha1((string) json_encode($records));
        $previous = Cache::get($key);
        Cache::put($key, $fingerprint, now()->addDays(self::SNAPSHOT_TTL_DAYS));

        $details['changed'] = $previous !== null && $previous !== $fingerprint;

        return CheckOutcome::passed(null, null, $details);
    }
}
