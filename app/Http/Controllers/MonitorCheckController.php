<?php

namespace App\Http\Controllers;

use App\Enums\MonitorStatus;
use App\Http\Requests\MonitorCheckRequest;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\MonitorCustomCheckRunner;
use App\Services\MonitorPlanLimits;
use App\Support\MonitorErrorPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A monitor egyedi ellenőrzései (a weboldal saját állapot-végpontjai): létrehozás, a végpont-útmutatóval
 * kiegészített részletoldal, szerkesztés, törlés, token-csere és azonnali próba. Minden művelet csak a monitor
 * tulajdonosáé (MonitorPolicy), és csak HTTP-típusú monitorhoz: TCP portnak nincs URL-je.
 */
class MonitorCheckController extends Controller
{
    public function store(MonitorCheckRequest $request, Monitor $monitor, MonitorPlanLimits $limits): RedirectResponse
    {
        Gate::authorize('update', $monitor);

        if (! $monitor->type->usesUrl()) {
            return redirect()->route('monitors.show', $monitor)->with('error', __('monitoring.checks.flash.not_supported'));
        }

        $plan = $limits->plan($request->user());

        if ($monitor->checks()->count() >= $plan->customCheckLimit()) {
            return redirect()->route('monitors.show', $monitor)->with('error', __('monitoring.checks.limit_reached', ['plan' => $plan->label(), 'limit' => $plan->customCheckLimit()]));
        }

        $check = new MonitorCheck($request->checkData());
        $check->monitor()->associate($monitor);
        $check->token = MonitorCheck::newToken();
        $check->save();

        return redirect()->route('monitors.checks.show', [$monitor, $check])->with('success', __('monitoring.checks.flash.created'));
    }

    public function show(Monitor $monitor, MonitorCheck $check): View
    {
        Gate::authorize('view', $monitor);
        $this->assertBelongs($monitor, $check);

        $check->setRelation('monitor', $monitor);

        return view('monitoring.checks.show', [
            'monitor' => $monitor,
            'check' => $check,
        ]);
    }

    public function update(MonitorCheckRequest $request, Monitor $monitor, MonitorCheck $check): RedirectResponse
    {
        $this->assertBelongs($monitor, $check);

        $check->fill($request->checkData());
        // Más cím vagy más feltételek mellett a korábbi eredmény nem érvényes: tiszta lappal indul.
        $check->forceFill([
            'status' => MonitorStatus::Pending,
            'consecutive_failures' => 0,
            'failing_since' => null,
            'last_checked_at' => null,
            'last_status_code' => null,
            'last_response_time_ms' => null,
            'last_error' => null,
        ])->save();

        return redirect()->route('monitors.checks.show', [$monitor, $check])->with('success', __('monitoring.checks.flash.updated'));
    }

    public function destroy(Monitor $monitor, MonitorCheck $check): RedirectResponse
    {
        Gate::authorize('update', $monitor);
        $this->assertBelongs($monitor, $check);

        $check->delete();

        return redirect()->route('monitors.show', $monitor)->with('success', __('monitoring.checks.flash.deleted'));
    }

    public function regenerateToken(Monitor $monitor, MonitorCheck $check): RedirectResponse
    {
        Gate::authorize('update', $monitor);
        $this->assertBelongs($monitor, $check);

        $check->forceFill(['token' => MonitorCheck::newToken()])->save();

        return redirect()->route('monitors.checks.show', [$monitor, $check])->with('success', __('monitoring.checks.flash.token_regenerated'));
    }

    /**
     * Azonnali próba: ugyanúgy lefuttatja az ellenőrzést, mint az ütemezett ciklus (az állapotát is frissíti),
     * és az eredményt megmutatja - így a végpont elkészítése közben nem kell megvárni a következő ciklust.
     */
    public function run(Monitor $monitor, MonitorCheck $check, MonitorCustomCheckRunner $runner, MonitorErrorPresenter $errors): RedirectResponse
    {
        Gate::authorize('update', $monitor);
        $this->assertBelongs($monitor, $check);

        $check->setRelation('monitor', $monitor);
        $outcome = $runner->run($check);

        $redirect = redirect()->route('monitors.checks.show', [$monitor, $check]);

        return $outcome->passed
            ? $redirect->with('success', __('monitoring.checks.flash.test_ok', ['status' => $outcome->statusCode, 'time' => $outcome->responseTimeMs]))
            : $redirect->with('error', __('monitoring.checks.flash.test_failed', ['cause' => $errors->describe($outcome->error)]));
    }

    /**
     * Idegen monitor ellenőrzése 404: a válaszból nem derül ki, hogy létezik-e.
     */
    private function assertBelongs(Monitor $monitor, MonitorCheck $check): void
    {
        abort_unless($check->monitor_id === $monitor->id, 404);
    }
}
