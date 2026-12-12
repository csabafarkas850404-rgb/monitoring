<?php

namespace App\Services;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\Checks\CheckOutcome;
use App\Services\Checks\CustomEndpointCheck;

/**
 * A monitor egyedi ellenőrzéseinek futtatása: a csomag korlátján belüli (létrehozás szerinti első N)
 * ellenőrzés fut, mindegyik a saját állapotát frissíti. Egy ellenőrzés váratlan hibája nem akasztja meg a
 * többit és az elérhetőségi ciklust sem.
 */
class MonitorCustomCheckRunner
{
    public function __construct(
        private readonly CustomEndpointCheck $endpoint,
        private readonly MonitorCheckStateUpdater $state,
        private readonly MonitorPlanLimits $limits,
    ) {}

    public function runAll(Monitor $monitor): void
    {
        if (! $monitor->type->usesUrl() || $monitor->user === null) {
            return;
        }

        $limit = $this->limits->customCheckLimit($monitor->user);

        foreach ($monitor->checks()->limit($limit)->get() as $check) {
            $check->setRelation('monitor', $monitor);

            try {
                $this->run($check);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Egyetlen egyedi ellenőrzés lefuttatása és az állapotának frissítése (a "Próba" gomb is ezt hívja).
     */
    public function run(MonitorCheck $check): CheckOutcome
    {
        $outcome = $this->endpoint->run($check);

        $this->state->apply($check, $outcome);

        return $outcome;
    }
}
