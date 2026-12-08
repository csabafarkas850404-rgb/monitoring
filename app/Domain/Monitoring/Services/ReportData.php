<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * A havi riport adatai (ügynökségi csomagok): monitoronként uptime, átlagos válaszidő, kiesések
 * és az SSL-lejárat; a napi aggregátumokból (monitor_daily_stats) és a kiesés-naplóból számolva,
 * így a nyers mérések megőrzési idejétől függetlenül pontos. Az uptime a mérések számával
 * súlyozott. A csoportszűrő: null = mind, 'none' = csoport nélküliek, szám = a csoport azonosítója.
 */
class ReportData
{
    /**
     * @return array{
     *     month: CarbonImmutable,
     *     rows: list<array{monitor: Monitor, uptime: float|null, previous_uptime: float|null, avg_response_ms: int|null, incidents: int, downtime_minutes: int, health_score: int|null, ssl_days: int|null}>,
     *     summary: array{uptime: float|null, previous_uptime: float|null, incidents: int, downtime_minutes: int, monitors: int},
     * }
     */
    public function forMonth(User $user, CarbonImmutable $month, ?string $group = null): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $previousStart = $start->subMonth();

        $monitors = $this->monitors($user, $group);
        $ids = $monitors->pluck('id')->all();

        $current = $this->statsByMonitor($ids, $start, $end);
        $previous = $this->statsByMonitor($ids, $previousStart, $start);
        $incidents = $this->incidentsByMonitor($ids, $start, $end);

        $rows = [];
        $sum = ['checks' => 0, 'failures' => 0, 'previous_checks' => 0, 'previous_failures' => 0, 'incidents' => 0, 'downtime' => 0];

        foreach ($monitors as $monitor) {
            $stats = $current[$monitor->id] ?? ['checks' => 0, 'failures' => 0, 'avg' => null];
            $prev = $previous[$monitor->id] ?? ['checks' => 0, 'failures' => 0, 'avg' => null];
            $inc = $incidents[$monitor->id] ?? ['count' => 0, 'minutes' => 0];

            $rows[] = [
                'monitor' => $monitor,
                'uptime' => $this->percent($stats['checks'], $stats['failures']),
                'previous_uptime' => $this->percent($prev['checks'], $prev['failures']),
                'avg_response_ms' => $stats['avg'],
                'incidents' => $inc['count'],
                'downtime_minutes' => $inc['minutes'],
                'health_score' => $monitor->health_score,
                'ssl_days' => $monitor->ssl_expires_at === null ? null : (int) max(0, floor(CarbonImmutable::now()->diffInDays($monitor->ssl_expires_at, false))),
            ];

            $sum['checks'] += $stats['checks'];
            $sum['failures'] += $stats['failures'];
            $sum['previous_checks'] += $prev['checks'];
            $sum['previous_failures'] += $prev['failures'];
            $sum['incidents'] += $inc['count'];
            $sum['downtime'] += $inc['minutes'];
        }

        return [
            'month' => $start,
            'rows' => $rows,
            'summary' => [
                'uptime' => $this->percent($sum['checks'], $sum['failures']),
                'previous_uptime' => $this->percent($sum['previous_checks'], $sum['previous_failures']),
                'incidents' => $sum['incidents'],
                'downtime_minutes' => $sum['downtime'],
                'monitors' => count($rows),
            ],
        ];
    }

    /**
     * @return Collection<int, Monitor>
     */
    private function monitors(User $user, ?string $group)
    {
        $query = Monitor::query()->with('group')->where('user_id', $user->id)->orderBy('name');

        if ($group === 'none') {
            $query->whereNull('monitor_group_id');
        } elseif ($group !== null && ctype_digit($group)) {
            $query->where('monitor_group_id', (int) $group);
        }

        return $query->get();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{checks: int, failures: int, avg: int|null}>
     */
    private function statsByMonitor(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ids === []) {
            return [];
        }

        $result = [];

        MonitorDailyStat::query()
            ->whereIn('monitor_id', $ids)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->toDateString())
            ->selectRaw('monitor_id, sum(checks) as checks, sum(failures) as failures, sum(avg_response_ms * checks) as weighted_ms, sum(case when avg_response_ms is null then 0 else checks end) as timed_checks')
            ->groupBy('monitor_id')
            ->get()
            ->each(function (MonitorDailyStat $row) use (&$result): void {
                $timed = (int) $row->getAttribute('timed_checks');

                $result[(int) $row->getAttribute('monitor_id')] = [
                    'checks' => (int) $row->getAttribute('checks'),
                    'failures' => (int) $row->getAttribute('failures'),
                    'avg' => $timed === 0 ? null : (int) round((float) $row->getAttribute('weighted_ms') / $timed),
                ];
            });

        return $result;
    }

    /**
     * A hónappal átfedő kiesések; az időtartam a hónap határaira vágva (a még nyitott kiesés "mostig").
     *
     * @param  list<int>  $ids
     * @return array<int, array{count: int, minutes: int}>
     */
    private function incidentsByMonitor(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ids === []) {
            return [];
        }

        $result = [];
        $now = CarbonImmutable::now();

        MonitorIncident::query()
            ->whereIn('monitor_id', $ids)
            ->where('started_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('resolved_at')->orWhere('resolved_at', '>', $from))
            ->get()
            ->each(function (MonitorIncident $incident) use (&$result, $from, $to, $now): void {
                $begin = $incident->started_at->greaterThan($from) ? $incident->started_at : $from;
                $finish = $incident->resolved_at ?? $now;
                $finish = $finish->lessThan($to) ? $finish : $to;
                $minutes = $finish->greaterThan($begin) ? (int) round($begin->diffInSeconds($finish) / 60) : 0;

                $entry = $result[$incident->monitor_id] ?? ['count' => 0, 'minutes' => 0];
                $result[$incident->monitor_id] = ['count' => $entry['count'] + 1, 'minutes' => $entry['minutes'] + $minutes];
            });

        return $result;
    }

    private function percent(int $checks, int $failures): ?float
    {
        return $checks === 0 ? null : round(($checks - $failures) / $checks * 100, 2);
    }
}
