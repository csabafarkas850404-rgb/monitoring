<?php

namespace App\Services;

use App\Models\MonitorDailyStat;
use App\Models\MonitorIncident;
use App\Models\StatusPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A publikus státuszoldal (status-page.show) adatai: összesített állapot,
 * monitoronként a 90 napos uptime-sáv, és a legutóbbi incidensek. Csak
 * egyszerű (szerializálható) értékeket ad vissza, mert rövid ideig cache-elve
 * van (a jelszó-ellenőrzés és a megjelenítés a cache-en kívül marad). Belső
 * részletet (hibaokot, URL-t) szándékosan nem tartalmaz: a látogató csak azt
 * látja, hogy a szolgáltatás működik-e.
 */
class StatusPageData
{
    public const int DAYS = 90;

    public const int CACHE_SECONDS = 45;

    private const int INCIDENT_DAYS = 14;

    /**
     * @return array{overall: string, monitors: list<array{name: string, status: string, uptime: float|null, days: list<array{date: string, uptime: float|null}>}>, incidents: list<array{monitor: string, started_at: string, resolved_at: string|null}>, generated_at: string}
     */
    public function for(StatusPage $page): array
    {
        return Cache::remember(self::cacheKey($page), self::CACHE_SECONDS, fn (): array => $this->build($page));
    }

    public static function cacheKey(StatusPage $page): string
    {
        return "monitoring:status-page:{$page->id}";
    }

    public static function forget(StatusPage $page): void
    {
        Cache::forget(self::cacheKey($page));
    }

    /**
     * @return array<string, mixed>
     */
    private function build(StatusPage $page): array
    {
        $monitors = $page->monitors()->get();
        $ids = $monitors->pluck('id')->all();
        $today = CarbonImmutable::today();
        $from = $today->subDays(self::DAYS - 1);

        $stats = MonitorDailyStat::query()
            ->whereIn('monitor_id', $ids)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $today->toDateString())
            ->get(['monitor_id', 'date', 'checks', 'failures'])
            ->groupBy('monitor_id');

        $todayRows = DB::table('monitor_check_results')
            ->whereIn('monitor_id', $ids)
            ->where('checked_at', '>=', $today)
            ->selectRaw('monitor_id, count(*) as checks, sum(case when is_up = 1 then 0 else 1 end) as failures')
            ->groupBy('monitor_id')
            ->get()
            ->keyBy('monitor_id');

        $rows = [];
        foreach ($monitors as $monitor) {
            $byDate = ($stats[$monitor->id] ?? collect())->keyBy(fn (MonitorDailyStat $stat): string => $stat->date->toDateString());
            $days = [];
            $checks = 0;
            $failures = 0;

            for ($i = 0; $i < self::DAYS; $i++) {
                $date = $from->addDays($i);
                $isToday = $date->isSameDay($today);
                $dayChecks = $isToday ? (int) ($todayRows[$monitor->id]->checks ?? 0) : (int) ($byDate[$date->toDateString()]->checks ?? 0);
                $dayFailures = $isToday ? (int) ($todayRows[$monitor->id]->failures ?? 0) : (int) ($byDate[$date->toDateString()]->failures ?? 0);

                $checks += $dayChecks;
                $failures += $dayFailures;
                $days[] = ['date' => $date->toDateString(), 'uptime' => $dayChecks === 0 ? null : round(($dayChecks - $dayFailures) / $dayChecks * 100, 2)];
            }

            $rows[] = [
                'name' => (string) ($monitor->pivot->display_name ?: $monitor->name),
                'status' => $monitor->displayStatus(),
                'uptime' => $checks === 0 ? null : round(($checks - $failures) / $checks * 100, 2),
                'days' => $days,
            ];
        }

        $names = $monitors->mapWithKeys(fn ($monitor): array => [$monitor->id => (string) ($monitor->pivot->display_name ?: $monitor->name)]);

        $incidents = MonitorIncident::query()
            ->whereIn('monitor_id', $ids)
            ->where(fn ($query) => $query->whereNull('resolved_at')->orWhere('started_at', '>=', $today->subDays(self::INCIDENT_DAYS)))
            ->orderByDesc('started_at')
            ->limit(30)
            ->get()
            ->map(fn (MonitorIncident $incident): array => [
                'monitor' => $names[$incident->monitor_id] ?? '',
                'started_at' => $incident->started_at->toIso8601String(),
                'resolved_at' => $incident->resolved_at?->toIso8601String(),
            ])
            ->all();

        return [
            'overall' => $this->overall(array_column($rows, 'status')),
            'monitors' => $rows,
            'incidents' => $incidents,
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }

    /**
     * Az összesített állapot a nem szüneteltetett, nem karbantartás alatti monitorokból: outage, degraded,
     * operational, vagy unknown; ha minden aktív monitor karbantartás alatt áll, maintenance.
     *
     * @param  list<string>  $statuses
     */
    private function overall(array $statuses): string
    {
        $live = array_values(array_filter($statuses, fn (string $status): bool => ! in_array($status, ['paused', 'maintenance'], true)));

        return match (true) {
            $live === [] && in_array('maintenance', $statuses, true) => 'maintenance',
            $live === [] => 'unknown',
            in_array('down', $live, true) => 'outage',
            in_array('degraded', $live, true) => 'degraded',
            in_array('pending', $live, true) && ! in_array('up', $live, true) => 'unknown',
            default => 'operational',
        };
    }
}
