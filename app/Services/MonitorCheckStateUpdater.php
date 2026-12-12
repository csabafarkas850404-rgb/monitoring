<?php

namespace App\Services;

use App\Enums\MonitorStatus;
use App\Events\MonitorCheckRecovered;
use App\Events\MonitorCheckWentDown;
use App\Models\MonitorCheck;
use App\Services\Checks\CheckOutcome;
use Carbon\CarbonImmutable;

/**
 * Egy egyedi ellenőrzés eredményéből frissíti az ellenőrzés állapotát, a monitorétól (MonitorStateUpdater)
 * azonos flapping-védelemmel: az első hiba után "degraded", a "down" és a riasztás csak a
 * config('monitoring.failures_before_down') számú egymást követő hiba után jön; az első siker lezárja.
 * Külön incidens-sor nincs: a hibasorozat kezdetét a failing_since őrzi.
 */
class MonitorCheckStateUpdater
{
    public function apply(MonitorCheck $check, CheckOutcome $outcome): void
    {
        $now = CarbonImmutable::now();

        $check->last_checked_at = $now;
        $check->last_status_code = $outcome->statusCode;
        $check->last_response_time_ms = $outcome->responseTimeMs;
        $check->last_error = $outcome->error;

        if ($outcome->passed) {
            $this->markUp($check);

            return;
        }

        if ($check->consecutive_failures === 0) {
            $check->failing_since = $now;
        }

        $check->consecutive_failures++;

        if ($check->consecutive_failures < (int) config('monitoring.failures_before_down')) {
            $check->status = MonitorStatus::Degraded;
            $check->save();

            return;
        }

        $wasDown = $check->status === MonitorStatus::Down;
        $check->status = MonitorStatus::Down;
        $check->save();

        if (! $wasDown) {
            MonitorCheckWentDown::dispatch($check);
        }
    }

    private function markUp(MonitorCheck $check): void
    {
        $wasDown = $check->status === MonitorStatus::Down;
        $failingSince = $check->failing_since;

        $check->consecutive_failures = 0;
        $check->failing_since = null;
        $check->status = MonitorStatus::Up;
        $check->save();

        if ($wasDown && $failingSince !== null) {
            MonitorCheckRecovered::dispatch($check, $failingSince);
        }
    }
}
