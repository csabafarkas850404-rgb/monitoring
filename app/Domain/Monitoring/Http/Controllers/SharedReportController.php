<?php

namespace App\Domain\Monitoring\Http\Controllers;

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
 * A csak olvasható, bejelentkezés nélkül megnyitható riport (az ügyfélnek küldött link). A tokent a
 * hash-e alapján keressük; ismeretlen token vagy ügynökségi csomagját elvesztett tulajdonos esetén 404.
 */
class SharedReportController extends Controller
{
    public function show(Request $request, string $token, MonitorPlanLimits $limits, ReportData $report): View
    {
        $share = $this->resolve($token, $limits);
        [$date, $data] = $this->data($request, $share, $report);

        return view('monitoring.reports.show', [
            'report' => $data,
            'group' => $share->group,
            'groupFilter' => $share->monitor_group_id === null ? '' : (string) $share->monitor_group_id,
            'groups' => collect(),
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->greaterThan(now()) ? null : $date->addMonth()->format('Y-m'),
            'shared' => true,
            'monthUrl' => fn (string $target, ?string $filter): string => route('shared-reports.show', ['token' => $token, 'month' => $target]),
            'pdfUrl' => route('shared-reports.pdf', ['token' => $token, 'month' => $date->format('Y-m')]),
            'shares' => collect(),
        ]);
    }

    public function pdf(Request $request, string $token, MonitorPlanLimits $limits, ReportData $report, ReportPdf $pdf): Response
    {
        $share = $this->resolve($token, $limits);
        [$date, $data] = $this->data($request, $share, $report);

        return response($pdf->render($data, $share->group), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($date, $share->group).'"',
        ]);
    }

    private function resolve(string $token, MonitorPlanLimits $limits): ReportShare
    {
        $share = ReportShare::query()->where('token_hash', ReportShare::hashToken($token))->with(['user', 'group'])->first();

        abort_if($share === null || ! $limits->plan($share->user)->hasAgencyFeatures(), 404);

        $share->forceFill(['last_used_at' => now()])->save();

        return $share;
    }

    /**
     * @return array{0: CarbonImmutable, 1: array{month: CarbonImmutable, rows: list<array<string, mixed>>, summary: array<string, mixed>}}
     */
    private function data(Request $request, ReportShare $share, ReportData $report): array
    {
        $requested = (string) $request->query('month', now()->subMonthNoOverflow()->format('Y-m'));
        $date = ReportMonth::parse($requested);
        abort_if($date === null, 404);

        $filter = $share->monitor_group_id === null ? null : (string) $share->monitor_group_id;

        return [$date, $report->forMonth($share->user, $date, $filter)];
    }
}
