<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\MonitorGroup;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * A havi riport PDF-je (dompdf). Távoli erőforrást nem tölt be, a betűtípus a DejaVu Sans (a magyar,
 * német, francia és spanyol ékezeteket tudja). A dompdf nem tud jobbról balra szedni és az arab betűket
 * kapcsolni, ezért arab felületnél a PDF angolul készül.
 */
class ReportPdf
{
    /**
     * @param  array{month: CarbonImmutable, rows: list<array<string, mixed>>, summary: array<string, mixed>}  $report
     */
    public function render(array $report, ?MonitorGroup $group, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $locale = $locale === 'ar' ? 'en' : $locale;

        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $html = view('monitoring.reports.pdf', [
                'report' => $report,
                'group' => $group,
                'monthLabel' => $report['month']->locale($locale)->isoFormat('MMMM YYYY'),
            ])->render();
        } finally {
            app()->setLocale($previous);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', [resource_path('views/monitoring/reports')]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function filename(CarbonImmutable $month, ?MonitorGroup $group): string
    {
        $name = 'report-'.$month->format('Y-m');

        if ($group !== null) {
            $slug = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $group->name), '-');
            $name .= $slug === '' ? '' : '-'.$slug;
        }

        return $name.'.pdf';
    }
}
