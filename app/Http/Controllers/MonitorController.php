<?php

namespace App\Http\Controllers;

use App\Enums\MonitorType;
use App\Http\Requests\MonitorRequest;
use App\Jobs\RunMonitorAuditJob;
use App\Jobs\RunMonitorCheckJob;
use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Models\MonitorGroup;
use App\Services\Audit\HealthScoreCalculator;
use App\Services\MonitorDashboardQuery;
use App\Services\MonitorPlanLimits;
use App\Services\MonitorUptimeCalculator;
use App\Services\ResponseTimeSeries;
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
    public function index(Request $request, MonitorDashboardQuery $dashboard, MonitorPlanLimits $limits): View
    {
        $user = $request->user();

        $filter = in_array($request->query('filter'), MonitorDashboardQuery::FILTERS, true) ? (string) $request->query('filter') : 'all';
        $sort = in_array($request->query('sort'), MonitorDashboardQuery::SORTS, true) ? (string) $request->query('sort') : 'status';
        $search = trim((string) $request->query('q', ''));

        $groupFilter = (string) $request->query('group', '');
        $monitors = $dashboard->paginate($user, $filter, $sort, $search, $groupFilter);
        $ids = $monitors->getCollection()->pluck('id');

        return view('monitoring.monitors.index', [
            'summary' => $dashboard->summary($user),
            'monitors' => $monitors,
            'sparklines' => $dashboard->sparklines($ids),
            'uptime' => $dashboard->uptimeLast24Hours($ids),
            'filter' => $filter,
            'sort' => $sort,
            'search' => $search,
            'plan' => $limits->plan($user),
            'groups' => $limits->plan($user)->hasAgencyFeatures() ? MonitorGroup::query()->where('user_id', $user->id)->orderBy('name')->get() : collect(),
            'groupFilter' => $groupFilter,
            'monitorCount' => $limits->monitorCount($user),
            'canCreate' => $limits->canCreateMonitor($user),
        ]);
    }

    public function create(Request $request, MonitorPlanLimits $limits): View|RedirectResponse
    {
        Gate::authorize('create', Monitor::class);

        if (! $limits->canCreateMonitor($request->user())) {
            return $this->limitReached($request, $limits);
        }

        // Az ingyenes audit-eszközből érkező "Monitor hozzáadása" gomb előtölti a címet.
        $prefill = trim((string) $request->query('url', ''));

        return view('monitoring.monitors.create', $this->formData(new Monitor([
            'name' => $prefill === '' ? null : (string) parse_url($prefill, PHP_URL_HOST),
            'url' => $prefill === '' ? null : mb_substr($prefill, 0, 2048),
            'type' => MonitorType::Http,
            'method' => 'GET',
            'check_interval_seconds' => 300,
            'timeout_seconds' => 10,
            'expected_status_min' => 200,
            'expected_status_max' => 399,
            'heartbeat_grace_minutes' => MonitorRequest::DEFAULT_HEARTBEAT_GRACE_MINUTES,
        ])));
    }

    public function store(MonitorRequest $request, MonitorPlanLimits $limits): RedirectResponse
    {
        Gate::authorize('create', Monitor::class);

        if (! $limits->canCreateMonitor($request->user())) {
            return $this->limitReached($request, $limits);
        }

        $monitor = new Monitor($request->validatedMonitorData());
        $monitor->user()->associate($request->user());
        $monitor->monitor_group_id = $this->resolveGroup($request)?->id;
        $this->syncHeartbeatState($monitor);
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

    public function show(Monitor $monitor, MonitorUptimeCalculator $uptime, ResponseTimeSeries $series, HealthScoreCalculator $health, MonitorPlanLimits $limits): View
    {
        Gate::authorize('view', $monitor);

        $audit = $monitor->latestAudit()->with('issues')->first();
        $plan = $limits->plan($monitor->user);

        return view('monitoring.monitors.show', [
            'monitor' => $monitor,
            'uptime' => $uptime->forMonitor($monitor),
            'series' => $series->last24Hours($monitor),
            'incidents' => $monitor->incidents()->latest('started_at')->limit(20)->get(),
            'audit' => $audit,
            'health' => $health->calculate($monitor, $audit),
            'channels' => $monitor->alertChannels()->orderBy('name')->get(),
            'checks' => $monitor->type->usesUrl() ? $monitor->checks()->get() : collect(),
            'checkLimit' => $plan->customCheckLimit(),
            'plan' => $plan,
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

        $monitor->fill($request->validatedMonitorData());
        $monitor->monitor_group_id = $this->resolveGroup($request)?->id;
        $this->syncHeartbeatState($monitor);
        $monitor->save();
        $monitor->alertChannels()->sync($request->alertChannelIds());

        return redirect()->route('monitors.show', $monitor)->with('success', __('monitoring.flash.updated'));
    }

    /**
     * Új titkos jelzés-címet ad a heartbeat monitornak (a régi azonnal érvénytelen), pl. ha kiszivárgott.
     */
    public function regenerateHeartbeatToken(Monitor $monitor): RedirectResponse
    {
        Gate::authorize('update', $monitor);
        abort_unless($monitor->type === MonitorType::Heartbeat, 404);

        $monitor->forceFill(['heartbeat_token' => Monitor::newHeartbeatToken()])->save();

        return back()->with('success', __('monitoring.heartbeat.flash_token'));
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

    public function resume(Monitor $monitor, MonitorPlanLimits $limits): RedirectResponse
    {
        Gate::authorize('update', $monitor);

        // A csomag korlátján kívüli (lefokozás miatt szüneteltetett) monitor csak csomagváltással folytatható.
        if ($monitor->paused_by_plan && ! $limits->isWithinMonitorLimit($monitor)) {
            return back()->with('error', __('monitoring.plan.resume_blocked', ['limit' => $limits->plan($monitor->user)->monitorLimit()]));
        }

        $monitor->update(['is_paused' => false]);
        $monitor->forceFill(['paused_by_plan' => false])->save();
        // Folytatáskor a következő percben ellenőrizzük. A heartbeat monitor a szünet alatt nem kapott (vagy nem
        // várt) jelzést: a folytatás új kezdet, különben azonnal leállna.
        $monitor->forceFill(['next_check_at' => now()]);
        if ($monitor->type === MonitorType::Heartbeat) {
            $monitor->forceFill(['last_ping_at' => now()]);
        }
        $monitor->save();

        return back()->with('success', __('monitoring.flash.resumed'));
    }

    /**
     * A heartbeat monitornak van jelzés-tokenje (létrehozáskor vagy típusváltáskor kap); más típusról a token
     * és a jelzés ideje törlődik.
     */
    private function syncHeartbeatState(Monitor $monitor): void
    {
        if ($monitor->type === MonitorType::Heartbeat) {
            $monitor->heartbeat_token ??= Monitor::newHeartbeatToken();

            // Egy meglévő monitor heartbeattá alakítása új kezdet: a régi létrehozási idő ne okozzon azonnali hibát.
            if ($monitor->exists && $monitor->isDirty('type')) {
                $monitor->last_ping_at = CarbonImmutable::now();
            }

            return;
        }

        $monitor->heartbeat_token = null;
        $monitor->last_ping_at = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Monitor $monitor): array
    {
        return [
            'monitor' => $monitor,
            'intervals' => app(MonitorPlanLimits::class)->allowedIntervals(auth()->user()),
            'types' => MonitorType::cases(),
            'channels' => AlertChannel::query()->where('user_id', auth()->id())->orderBy('name')->get(),
            'agency' => app(MonitorPlanLimits::class)->plan(auth()->user())->hasAgencyFeatures(),
            'groupNames' => MonitorGroup::query()->where('user_id', auth()->id())->orderBy('name')->pluck('name')->all(),
            'selectedChannelIds' => collect(old('alert_channel_ids', $monitor->exists ? $monitor->alertChannels()->pluck('alert_channels.id')->all() : []))->map(fn ($id): int => (int) $id)->all(),
        ];
    }

    /**
     * A megadott nevű ügyfélcsoport (a felhasználó sajátja): létezik, vagy létrejön.
     */
    private function resolveGroup(MonitorRequest $request): ?MonitorGroup
    {
        $name = $request->groupName();

        if ($name === null) {
            return null;
        }

        $group = MonitorGroup::query()->where('user_id', $request->user()->id)->where('name', $name)->first();

        if ($group === null) {
            $group = new MonitorGroup(['name' => $name]);
            $group->user()->associate($request->user());
            $group->save();
        }

        return $group;
    }

    private function limitReached(Request $request, MonitorPlanLimits $limits): RedirectResponse
    {
        $plan = $limits->plan($request->user());

        return redirect()->route('monitors.index')->with('error', __('monitoring.plan.monitor_limit_reached', ['limit' => $plan->monitorLimit(), 'plan' => $plan->label()]));
    }
}
