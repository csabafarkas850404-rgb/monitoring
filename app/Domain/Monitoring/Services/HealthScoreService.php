<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Audit\HealthScore;
use App\Domain\Monitoring\Audit\HealthScoreCalculator;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;

/**
 * A monitor health score-jának (újra)számítása és mentése: az audit után, és
 * az állapot váltásakor (leállás, helyreállás) is, hogy a pontszám ne
 * maradjon el a valóságtól a következő auditig.
 */
class HealthScoreService
{
    public function __construct(private readonly HealthScoreCalculator $calculator) {}

    public function refresh(Monitor $monitor, ?MonitorAudit $audit = null): HealthScore
    {
        $audit ??= $monitor->latestAudit()->with('issues')->first();
        $score = $this->calculator->calculate($monitor, $audit);

        $monitor->forceFill(['health_score' => $score->total])->save();
        $audit?->forceFill(['score' => $score->total])->save();

        return $score;
    }
}
