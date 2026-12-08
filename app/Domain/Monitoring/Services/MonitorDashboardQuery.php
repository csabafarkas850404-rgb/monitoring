<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Enums\HealthBand;
use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A monitor-dashboard (monitors.index) adatai egy felhasználónak: összesítő
 * számlálók, szűrt/rendezett/lapozott lista, és a lista soraihoz a 24 órás
 * uptime és a válaszidő-trendvonal. A trendvonal és az uptime a megjelenített
 * oldal monitoraira, EGY-EGY lekérdezéssel készül (nincs N+1).
 */
class MonitorDashboardQuery
{
    public const int PER_PAGE = 25;

    /**
     * Ennyi legutóbbi sikeres mérés rajzolja a trendvonalat soronként.
     */
    private const int SPARKLINE_POINTS = 30;

    public const array FILTERS = ['all', 'problems', 'up', 'paused'];

    public const array SORTS = ['status', 'name', 'ssl'];

    /**
     * @return array{up: int, degraded: int, down: int, pending: int, paused: int, open_incidents: int, total: int, healthy: int, warning: int, critical: int}
     */
    public function summary(User $user): array
    {
        $rows = Monitor::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, is_paused, count(*) as aggregate')
            ->groupBy('status', 'is_paused')
            ->get();

        $counts = ['up' => 0, 'degraded' => 0, 'down' => 0, 'pending' => 0, 'paused' => 0];

        foreach ($rows as $row) {
            $key = $row->is_paused ? 'paused' : $row->status->value;
            $counts[$key] += (int) $row->getAttribute('aggregate');
        }

        $health = Monitor::query()
            ->where('user_id', $user->id)
            ->where('is_paused', false)
            ->whereNotNull('health_score')
            ->selectRaw('sum(case when health_score >= ? then 1 else 0 end) as healthy, sum(case when health_score >= ? and health_score < ? then 1 else 0 end) as warning, sum(case when health_score < ? then 1 else 0 end) as critical', [HealthBand::HEALTHY_FROM, HealthBand::WARNING_FROM, HealthBand::HEALTHY_FROM, HealthBand::WARNING_FROM])
            ->first();

        return [
            ...$counts,
            'healthy' => (int) $health?->getAttribute('healthy'),
            'warning' => (int) $health?->getAttribute('warning'),
            'critical' => (int) $health?->getAttribute('critical'),
            'open_incidents' => MonitorIncident::query()
                ->whereNull('resolved_at')
                ->whereIn('monitor_id', Monitor::query()->where('user_id', $user->id)->select('id'))
                ->count(),
            'total' => array_sum($counts),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Monitor>
     */
    public function paginate(User $user, string $filter, string $sort, ?string $search, string $group = ''): LengthAwarePaginator
    {
        $query = Monitor::query()->with('group')->where('user_id', $user->id);

        if ($group === 'none') {
            $query->whereNull('monitor_group_id');
        } elseif (ctype_digit($group)) {
            $query->where('monitor_group_id', (int) $group);
        }

        match ($filter) {
            'problems' => $query->where('is_paused', false)->whereIn('status', [MonitorStatus::Down->value, MonitorStatus::Degraded->value]),
            'up' => $query->where('is_paused', false)->where('status', MonitorStatus::Up->value),
            'paused' => $query->where('is_paused', true),
            default => null,
        };

        if ($search !== null && $search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('url', 'like', $like)->orWhere('host', 'like', $like));
        }

        match ($sort) {
            'name' => $query->orderBy('name'),
            'ssl' => $query->orderByRaw('ssl_expires_at is null')->orderBy('ssl_expires_at')->orderBy('name'),
            default => $query->orderByRaw("case when is_paused = 1 then 4 when status = 'down' then 0 when status = 'degraded' then 1 when status = 'pending' then 2 else 3 end")->orderBy('name'),
        };

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * A legutóbbi válaszidők (ms, régi -> új) monitoronként a trendvonalhoz.
     *
     * @param  Collection<int, int>  $monitorIds
     * @return array<int, list<int>>
     */
    public function sparklines(Collection $monitorIds): array
    {
        if ($monitorIds->isEmpty()) {
            return [];
        }

        $since = CarbonImmutable::now()->subDay();
        $placeholders = implode(',', array_fill(0, $monitorIds->count(), '?'));

        $rows = DB::select(
            'select monitor_id, response_time_ms from ('
            .'select id, monitor_id, response_time_ms, checked_at, row_number() over (partition by monitor_id order by checked_at desc, id desc) as position '
            ."from monitor_check_results where monitor_id in ({$placeholders}) and checked_at >= ? and is_up = 1 and response_time_ms is not null"
            .') recent where position <= ? order by monitor_id, checked_at asc, id asc',
            [...$monitorIds->all(), $since, self::SPARKLINE_POINTS],
        );

        $series = [];
        foreach ($rows as $row) {
            $series[(int) $row->monitor_id][] = (int) $row->response_time_ms;
        }

        return $series;
    }

    /**
     * Az elmúlt 24 óra uptime-ja (%) monitoronként, a nyers mérésekből.
     *
     * @param  Collection<int, int>  $monitorIds
     * @return array<int, float>
     */
    public function uptimeLast24Hours(Collection $monitorIds): array
    {
        if ($monitorIds->isEmpty()) {
            return [];
        }

        $rows = DB::table('monitor_check_results')
            ->whereIn('monitor_id', $monitorIds->all())
            ->where('checked_at', '>=', CarbonImmutable::now()->subDay())
            ->selectRaw('monitor_id, count(*) as checks, sum(case when is_up = 1 then 1 else 0 end) as ups')
            ->groupBy('monitor_id')
            ->get();

        $uptime = [];
        foreach ($rows as $row) {
            $uptime[(int) $row->monitor_id] = round($row->ups / $row->checks * 100, 2);
        }

        return $uptime;
    }
}
