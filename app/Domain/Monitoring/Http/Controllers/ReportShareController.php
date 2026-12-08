<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Domain\Monitoring\Models\ReportShare;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Csak olvasható riport-linkek létrehozása és visszavonása (ügynökségi csomagok). A nyers token csak a
 * létrehozás utáni átirányításkor látszik (flash), tárolni csak a hash-ét tároljuk.
 */
class ReportShareController extends Controller
{
    public function store(Request $request, MonitorPlanLimits $limits): RedirectResponse
    {
        Gate::authorize('create', ReportShare::class);
        abort_unless($limits->plan($request->user())->hasAgencyFeatures(), 403);

        $request->validate(['group' => ['nullable', 'integer']]);

        $group = null;

        if ($request->filled('group')) {
            $group = MonitorGroup::query()->where('user_id', $request->user()->id)->find((int) $request->input('group'));
            abort_if($group === null, 404);
        }

        [, $token] = ReportShare::issue($request->user(), $group);

        return redirect()
            ->route('reports.show', ['month' => now()->subMonthNoOverflow()->format('Y-m'), 'group' => $group?->id])
            ->with('report_share_url', route('shared-reports.show', $token));
    }

    public function destroy(ReportShare $share): RedirectResponse
    {
        Gate::authorize('delete', $share);

        $group = $share->monitor_group_id;
        $share->delete();

        return redirect()
            ->route('reports.show', ['month' => now()->subMonthNoOverflow()->format('Y-m'), 'group' => $group])
            ->with('success', __('monitoring.reports.share_revoked'));
    }
}
