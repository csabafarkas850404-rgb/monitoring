<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use Carbon\CarbonImmutable;

/**
 * Egy monitor uptime-ja 24 órára, 7, 30 és 90 napra. A 24 óra a nyers
 * mérésekből, a többi a napi aggregátumokból (monitor_daily_stats, a lezárt
 * napok) és a mai nap eddigi nyers méréseiből számolódik - így akkor is
 * pontos marad, ha a nyers adatok megőrzési ideje rövidebb a vizsgált
 * időszaknál. Mérések számával súlyozott, nem a napi százalékok átlaga.
 */
class MonitorUptimeCalculator
{
    /**
     * @var array<string, int>
     */
    public const array PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90];

    /**
     * @return array{'24h': float|null, '7d': float|null, '30d': float|null, '90d': float|null}
     */
    public function forMonitor(Monitor $monitor): array
    {
        $now = CarbonImmutable::now();

        $result = ['24h' => $this->percentFromResults($monitor, $now->subDay(), $now)];

        $today = $this->counts($monitor, $now->startOfDay(), $now);

        foreach (self::PERIODS as $label => $days) {
            $from = $now->startOfDay()->subDays($days);
            $stats = MonitorDailyStat::query()
                ->where('monitor_id', $monitor->id)
                ->where('date', '>=', $from->toDateString())
                ->where('date', '<', $now->toDateString())
                ->selectRaw('sum(checks) as checks, sum(failures) as failures')
                ->first();

            $checks = (int) ($stats?->getAttribute('checks') ?? 0) + $today['checks'];
            $failures = (int) ($stats?->getAttribute('failures') ?? 0) + $today['failures'];

            $result[$label] = $checks === 0 ? null : round(($checks - $failures) / $checks * 100, 2);
        }

        return $result;
    }

    private function percentFromResults(Monitor $monitor, CarbonImmutable $from, CarbonImmutable $to): ?float
    {
        $counts = $this->counts($monitor, $from, $to);

        return $counts['checks'] === 0 ? null : round(($counts['checks'] - $counts['failures']) / $counts['checks'] * 100, 2);
    }

    /**
     * @return array{checks: int, failures: int}
     */
    private function counts(Monitor $monitor, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = MonitorCheckResult::query()->where('monitor_id', $monitor->id)->whereBetween('checked_at', [$from, $to]);

        return [
            'checks' => (clone $query)->count(),
            'failures' => (clone $query)->where('is_up', false)->count(),
        ];
    }
}
