<?php

namespace App\Domain\Monitoring\Support;

/**
 * A riport számainak egységes megjelenítése (weboldal és PDF).
 */
final class ReportFormat
{
    public static function percent(?float $value): string
    {
        return $value === null ? '–' : number_format($value, 2, '.', '').'%';
    }

    public static function minutes(int $total): string
    {
        $hours = intdiv($total, 60);

        return $hours > 0
            ? $hours.' '.__('monitoring.reports.hours_short').' '.($total % 60).' '.__('monitoring.reports.minutes_short')
            : $total.' '.__('monitoring.reports.minutes_short');
    }
}
