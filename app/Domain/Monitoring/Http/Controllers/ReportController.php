<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Domain\Monitoring\Services\ReportData;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A havi riport nyomtatható weboldala (ügynökségi csomagok). PDF-nek a böngésző "Nyomtatás / Mentés
 * PDF-ként" funkciója szolgál, így nincs szükség külön PDF-könyvtárra.
 */
class ReportController extends Controller
{
    public function show(Request $request, string $month, MonitorPlanLimits $limits, ReportData $report): View
    {
        $user = $request->user();

        if (! $limits->plan($user)->hasAgencyFeatures()) {
            return view('monitoring.reports.upgrade');
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m', $month);
        } catch (InvalidFormatException) {
            $date = null;
        }

        abort_if(! $date instanceof CarbonImmutable || $date->format('Y-m') !== $month || $date->greaterThan(now()), 404);

        $group = (string) $request->query('group', '');
        $selected = null;

        if (ctype_digit($group)) {
            $selected = MonitorGroup::query()->where('user_id', $user->id)->find((int) $group);
            abort_if($selected === null, 404);
        }

        return view('monitoring.reports.show', [
            'report' => $report->forMonth($user, $date, $group === '' ? null : $group),
            'group' => $selected,
            'groupFilter' => $group,
            'groups' => MonitorGroup::query()->where('user_id', $user->id)->orderBy('name')->get(),
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->startOfMonth()->greaterThan(now()) ? null : $date->addMonth()->format('Y-m'),
        ]);
    }
}
