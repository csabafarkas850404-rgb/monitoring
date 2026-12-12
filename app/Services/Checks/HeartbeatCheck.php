<?php

namespace App\Services\Checks;

use App\Enums\MonitorType;
use App\Models\Monitor;

/**
 * Heartbeat (cron) monitor: nem hálózati kérés, hanem a jelzés frissességét értékeli. Rendben van, ha az
 * utolsó jelzés óta nem telt el több, mint a várt időköz + a türelmi idő (lásd Monitor::heartbeatDeadline()).
 * A "heartbeat_missed" hibakód részlete az utolsó jelzés (vagy a létrehozás) óta eltelt percek száma.
 */
class HeartbeatCheck implements Check
{
    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->type === MonitorType::Heartbeat && $monitor->heartbeat_period_minutes !== null;
    }

    /**
     * Az első jelzésre még várunk-e (a monitor új, és a határidő nem járt le): ilyenkor nincs mit értékelni.
     */
    public function awaitingFirstPing(Monitor $monitor): bool
    {
        $deadline = $monitor->heartbeatDeadline();

        return $monitor->last_ping_at === null && $deadline !== null && $deadline->isFuture();
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        $deadline = $monitor->heartbeatDeadline();

        if ($deadline === null || $deadline->isFuture()) {
            return CheckOutcome::passed();
        }

        $since = $monitor->last_ping_at ?? $monitor->created_at;

        return CheckOutcome::failed('heartbeat_missed: '.(int) $since?->diffInMinutes(now()));
    }
}
