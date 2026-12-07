<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use Carbon\CarbonImmutable;

/**
 * Egy monitor elmúlt 24 órás méréseiből ritkított (15 perces kosarak) adatsor a
 * válaszidő-grafikonhoz: kosaranként az átlagos válaszidő, és hogy volt-e
 * kimaradás a kosárban.
 */
class ResponseTimeSeries
{
    private const int BUCKET_MINUTES = 15;

    /**
     * @return list<array{at: CarbonImmutable, avg_ms: int|null, had_failure: bool}>
     */
    public function last24Hours(Monitor $monitor): array
    {
        $now = CarbonImmutable::now();
        $start = $now->subDay();
        $bucketSeconds = self::BUCKET_MINUTES * 60;

        $buckets = [];

        MonitorCheckResult::query()
            ->where('monitor_id', $monitor->id)
            ->where('checked_at', '>=', $start)
            ->orderBy('checked_at')
            ->get(['checked_at', 'is_up', 'response_time_ms'])
            ->each(function (MonitorCheckResult $result) use (&$buckets, $start, $bucketSeconds): void {
                $index = intdiv($result->checked_at->getTimestamp() - $start->getTimestamp(), $bucketSeconds);
                $buckets[$index]['times'] ??= [];
                $buckets[$index]['failed'] ??= false;

                if ($result->is_up && $result->response_time_ms !== null) {
                    $buckets[$index]['times'][] = (int) $result->response_time_ms;
                }

                if (! $result->is_up) {
                    $buckets[$index]['failed'] = true;
                }
            });

        ksort($buckets);

        return array_map(fn (int $index): array => [
            'at' => $start->addSeconds($index * $bucketSeconds),
            'avg_ms' => $buckets[$index]['times'] === [] ? null : (int) round(array_sum($buckets[$index]['times']) / count($buckets[$index]['times'])),
            'had_failure' => $buckets[$index]['failed'],
        ], array_keys($buckets));
    }
}
