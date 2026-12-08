<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Domain\Monitoring\Models\ReportShare;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Domain\Monitoring\Services\ReportData;
use App\Domain\Monitoring\Services\ReportPdf;
use App\Domain\Monitoring\Support\ReportMonth;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * A havi riport weboldala (ügynökségi csomagok): böngészős nyomtatás, PDF-letöltés (dompdf) és a csak
 * olvasható megosztó linkek kezelése (lásd ReportShareController és SharedReportController).
 */
class ReportController extends Controller
{
    public function show(Request $request, string $month, MonitorPlanLimits $limits, ReportData $report): View
    {
        $user = $request->user();

        if (! $limits->plan($user)->hasAgencyFeatures()) {
            return view('monitoring.reports.upgrade');
        }

        $date = ReportMonth::parse($month);
        abort_if($date === null, 404);

        $group = (string) $request->query('group', '');
        $selected = $this->selectedGroup($request, $group);

        return view('monitoring.reports.show', [
            'report' => $report->forMonth($user, $date, $group === '' ? null : $group),
            'group' => $selected,
            'groupFilter' => $group,
            'groups' => MonitorGroup::query()->where('user_id', $user->id)->orderBy('name')->get(),
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->greaterThan(now()) ? null : $date->addMonth()->format('Y-m'),
            'shared' => false,
            'monthUrl' => fn (string $target, ?string $filter): string => route('reports.show', ['month' => $target, 'group' => $filter]),
            'pdfUrl' => route('reports.pdf', ['month' => $month, 'group' => $group ?: null]),
            'shares' => ReportShare::query()->where('user_id', $user->id)->with('group')->latest()->get(),
        ]);
    }

    public function pdf(Request $request, string $month, MonitorPlanLimits $limits, ReportData $report, ReportPdf $pdf): Response
    {
        $user = $request->user();
        abort_unless($limits->plan($user)->hasAgencyFeatures(), 403);

        $date = ReportMonth::parse($month);
        abort_if($date === null, 404);

        $group = (string) $request->query('group', '');
        $selected = $this->selectedGroup($request, $group);

        return $this->download($pdf, $report->forMonth($user, $date, $group === '' ? null : $group), $selected, $date);
    }

    /**
     * @param  array{month: CarbonImmutable, rows: list<array<string, mixed>>, summary: array<string, mixed>}  $data
     */
    private function download(ReportPdf $pdf, array $data, ?MonitorGroup $group, CarbonImmutable $month): Response
    {
        return response($pdf->render($data, $group), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($month, $group).'"',
        ]);
    }

    private function selectedGroup(Request $request, string $group): ?MonitorGroup
    {
        if (! ctype_digit($group)) {
            return null;
        }

        $selected = MonitorGroup::query()->where('user_id', $request->user()->id)->find((int) $group);
        abort_if($selected === null, 404);

        return $selected;
    }
}
