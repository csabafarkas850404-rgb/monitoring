<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Audit\HealthScoreCalculator;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Http\Requests\MonitorRequest;
use App\Domain\Monitoring\Jobs\RunMonitorAuditJob;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorDashboardQuery;
use App\Domain\Monitoring\Services\MonitorUptimeCalculator;
use App\Domain\Monitoring\Services\ResponseTimeSeries;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A felhasználó monitorjai: dashboard (lista), létrehozás, részletoldal,
 * szerkesztés, törlés, szüneteltetés. Minden művelet csak a tulajdonosé
 * (MonitorPolicy).
 */
class MonitorController extends Controller
{
    public function index(Request $request, MonitorDashboardQuery $dashboard): View
    {
        $user = $request->user();

        $filter = in_array($request->query('filter'), MonitorDashboardQuery::FILTERS, true) ? (string) $request->query('filter') : 'all';
        $sort = in_array($request->query('sort'), MonitorDashboardQuery::SORTS, true) ? (string) $request->query('sort') : 'status';
        $search = trim((string) $request->query('q', ''));

        $monitors = $dashboard->paginate($user, $filter, $sort, $search);
        $ids = $monitors->getCollection()->pluck('id');

        return view('monitoring.monitors.index', [
            'summary' => $dashboard->summary($user),
            'monitors' => $monitors,
            'sparklines' => $dashboard->sparklines($ids),
            'uptime' => $dashboard->uptimeLast24Hours($ids),
            'filter' => $filter,
            'sort' => $sort,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Monitor::class);

        return view('monitoring.monitors.create', $this->formData(new Monitor([
            'type' => MonitorType::Http,
            'method' => 'GET',
            'check_interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_min' => 200,
            'expected_status_max' => 399,
        ])));
    }

    public function store(MonitorRequest $request): RedirectResponse
    {
        Gate::authorize('create', Monitor::class);

        $monitor = new Monitor($request->validatedMonitorData());
        $monitor->user()->associate($request->user());
        // A következő ciklus egy intervallummal később jön: az első ellenőrzést rögtön, külön indítjuk.
        $monitor->next_check_at = CarbonImmutable::now()->addSeconds($monitor->check_interval_seconds);
        $monitor->save();
        $monitor->alertChannels()->sync($request->alertChannelIds());

        RunMonitorCheckJob::dispatch($monitor->id);

        if ($monitor->type->usesUrl()) {
            RunMonitorAuditJob::dispatch($monitor->id);
        }

        return redirect()->route('monitors.show', $monitor)->with('success', __('monitoring.flash.created'));
    }

    public function show(Monitor $monitor, MonitorUptimeCalculator $uptime, ResponseTimeSeries $series, HealthScoreCalculator $health): View
    {
        Gate::authorize('view', $monitor);

        $audit = $monitor->latestAudit()->with('issues')->first();

        return view('monitoring.monitors.show', [
            'monitor' => $monitor,
            'uptime' => $uptime->forMonitor($monitor),
            'series' => $series->last24Hours($monitor),
            'incidents' => $monitor->incidents()->latest('started_at')->limit(20)->get(),
            'audit' => $audit,
            'health' => $health->calculate($monitor, $audit),
            'channels' => $monitor->alertChannels()->orderBy('name')->get(),
        ]);
    }

    public function edit(Monitor $monitor): View
    {
        Gate::authorize('update', $monitor);

        return view('monitoring.monitors.edit', $this->formData($monitor));
    }

    public function update(MonitorRequest $request, Monitor $monitor): RedirectResponse
    {
        Gate::authorize('update', $monitor);

        $monitor->fill($request->validatedMonitorData())->save();
        $monitor->alertChannels()->sync($request->alertChannelIds());

        return redirect()->route('monitors.show', $monitor)->with('success', __('monitoring.flash.updated'));
    }

    public function destroy(Monitor $monitor): RedirectResponse
    {
        Gate::authorize('delete', $monitor);

        $monitor->delete();

        return redirect()->route('monitors.index')->with('success', __('monitoring.flash.deleted'));
    }

    public function pause(Monitor $monitor): RedirectResponse
    {
        Gate::authorize('update', $monitor);

        $monitor->update(['is_paused' => true]);

        return back()->with('success', __('monitoring.flash.paused'));
    }

    public function resume(Monitor $monitor): RedirectResponse
    {
        Gate::authorize('update', $monitor);

        $monitor->update(['is_paused' => false]);
        // Folytatáskor a következő percben ellenőrizzük.
        $monitor->forceFill(['next_check_at' => now()])->save();

        return back()->with('success', __('monitoring.flash.resumed'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Monitor $monitor): array
    {
        return [
            'monitor' => $monitor,
            'intervals' => MonitorRequest::INTERVALS,
            'types' => MonitorType::cases(),
            'channels' => AlertChannel::query()->where('user_id', auth()->id())->orderBy('name')->get(),
            'selectedChannelIds' => collect(old('alert_channel_ids', $monitor->exists ? $monitor->alertChannels()->pluck('alert_channels.id')->all() : []))->map(fn ($id): int => (int) $id)->all(),
        ];
    }
}
