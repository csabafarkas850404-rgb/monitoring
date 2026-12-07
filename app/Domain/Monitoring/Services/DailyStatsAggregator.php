<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use Carbon\CarbonImmutable;

/**
 * Egy nap nyers méréseiből monitoronként napi aggregátumot készít
 * (mérések és hibák száma, uptime %, átlag és p95 válaszidő). Idempotens: az
 * újrafuttatás ugyanarra a napra felülírja az előző eredményt. A nap határait
 * az alkalmazás időzónája adja.
 */
class DailyStatsAggregator
{
    /**
     * @return int hány monitor aggregátuma készült el
     */
    public function aggregate(CarbonImmutable $date): int
    {
        $start = $date->startOfDay();
        $end = $date->endOfDay();

        $monitorIds = MonitorCheckResult::query()
            ->whereBetween('checked_at', [$start, $end])
            ->distinct()
            ->pluck('monitor_id');

        foreach ($monitorIds as $monitorId) {
            $this->aggregateMonitor((int) $monitorId, $date, $start, $end);
        }

        return $monitorIds->count();
    }

    private function aggregateMonitor(int $monitorId, CarbonImmutable $date, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $day = MonitorCheckResult::query()
            ->where('monitor_id', $monitorId)
            ->whereBetween('checked_at', [$start, $end]);

        $checks = (clone $day)->count();
        $failures = (clone $day)->where('is_up', false)->count();

        /** @var list<int> $responseTimes */
        $responseTimes = (clone $day)
            ->where('is_up', true)
            ->whereNotNull('response_time_ms')
            ->orderBy('response_time_ms')
            ->pluck('response_time_ms')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();

        MonitorDailyStat::query()->updateOrCreate(
            ['monitor_id' => $monitorId, 'date' => $date->toDateString()],
            [
                'checks' => $checks,
                'failures' => $failures,
                'uptime_percent' => $checks === 0 ? 100 : round(($checks - $failures) / $checks * 100, 2),
                'avg_response_ms' => $responseTimes === [] ? null : (int) round(array_sum($responseTimes) / count($responseTimes)),
                'p95_response_ms' => $responseTimes === [] ? null : $this->percentile($responseTimes, 95),
            ],
        );
    }

    /**
     * Nearest-rank percentilis egy növekvően rendezett listából.
     *
     * @param  list<int>  $sorted
     */
    private function percentile(array $sorted, int $percent): int
    {
        $rank = (int) ceil($percent / 100 * count($sorted));

        return $sorted[max(0, $rank - 1)];
    }
}
