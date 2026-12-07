<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Events\MonitorRecovered;
use App\Domain\Monitoring\Events\MonitorWentDown;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use Carbon\CarbonImmutable;

/**
 * Egy elérhetőségi ellenőrzés eredményéből frissíti a monitor állapotát, és
 * kezeli az incidenseket. Flapping elleni védelem: az első hiba után a monitor
 * csak "degraded", a "down" állapot és az incidens a
 * config('monitoring.failures_before_down') számú egymást követő hiba után áll
 * be; az első sikeres ellenőrzés lezárja az incidenst.
 *
 * Az eredmény (MonitorCheckResult) mentése a hívó dolga: ez a szolgáltatás a
 * már elmentett eredményekből számolja az incidens kezdetét.
 */
class MonitorStateUpdater
{
    public function apply(Monitor $monitor, CheckOutcome $outcome): void
    {
        $monitor->last_checked_at = CarbonImmutable::now();

        if ($outcome->passed) {
            $this->markUp($monitor);

            return;
        }

        $monitor->consecutive_failures++;

        if ($monitor->consecutive_failures < (int) config('monitoring.failures_before_down')) {
            $monitor->status = MonitorStatus::Degraded;
            $monitor->save();

            return;
        }

        $this->markDown($monitor, $outcome);
    }

    private function markUp(Monitor $monitor): void
    {
        $wasDown = $monitor->status === MonitorStatus::Down;

        $monitor->consecutive_failures = 0;
        $monitor->status = MonitorStatus::Up;
        $monitor->save();

        if (! $wasDown) {
            return;
        }

        app(HealthScoreService::class)->refresh($monitor);

        $incident = $this->openIncident($monitor);

        if ($incident !== null) {
            $incident->forceFill(['resolved_at' => now()])->save();
            MonitorRecovered::dispatch($monitor, $incident);
        }
    }

    private function markDown(Monitor $monitor, CheckOutcome $outcome): void
    {
        $alreadyDown = $monitor->status === MonitorStatus::Down;

        $monitor->status = MonitorStatus::Down;
        $monitor->save();

        if (! $alreadyDown) {
            app(HealthScoreService::class)->refresh($monitor);
        }

        $incident = $this->openIncident($monitor);

        if ($incident !== null) {
            $incident->update(['last_error' => $outcome->error]);

            return;
        }

        $incident = $monitor->incidents()->create([
            'started_at' => $this->firstFailureAt($monitor),
            'cause' => $outcome->error === null ? null : trim(explode(':', $outcome->error)[0]),
            'last_error' => $outcome->error,
        ]);

        if (! $alreadyDown) {
            MonitorWentDown::dispatch($monitor, $incident);
        }
    }

    private function openIncident(Monitor $monitor): ?MonitorIncident
    {
        return $monitor->incidents()->whereNull('resolved_at')->latest('started_at')->first();
    }

    /**
     * Az aktuális hibasorozat első hibás ellenőrzésének ideje.
     */
    private function firstFailureAt(Monitor $monitor): CarbonImmutable
    {
        $firstFailure = $monitor->checkResults()
            ->where('is_up', false)
            ->orderByDesc('checked_at')
            ->offset(max(1, $monitor->consecutive_failures) - 1)
            ->limit(1)
            ->value('checked_at');

        return $firstFailure === null ? CarbonImmutable::now() : CarbonImmutable::parse($firstFailure);
    }
}
