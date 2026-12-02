<?php

namespace App\Enums;

/**
 * App\Jobs\TriageUserReportJob tölti ki - SOSEM a felhasználó/admin, csak
 * tájékoztató jellegű, a döntést (dismiss/action) mindig egy admin hozza
 * meg, az AI csak sorrendezéshez/gyors áttekintéshez ad támpontot.
 */
enum ReportPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Alacsony',
            self::Medium => 'Közepes',
            self::High => 'Magas',
            self::Critical => 'Kritikus',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Low => 'bg-secondary',
            self::Medium => 'bg-info text-dark',
            self::High => 'bg-warning text-dark',
            self::Critical => 'bg-danger',
        };
    }

    /**
     * Rendezéshez - magasabb szám = sürgősebb, lásd AdminReportController::index().
     */
    public function weight(): int
    {
        return match ($this) {
            self::Low => 0,
            self::Medium => 1,
            self::High => 2,
            self::Critical => 3,
        };
    }
}
