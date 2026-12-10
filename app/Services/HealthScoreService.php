<?php

namespace App\Services;

use App\Models\Monitor;
use App\Models\MonitorAudit;
use App\Services\Audit\HealthScore;
use App\Services\Audit\HealthScoreCalculator;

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
