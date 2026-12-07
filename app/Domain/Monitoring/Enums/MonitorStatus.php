<?php

namespace App\Domain\Monitoring\Enums;

/**
 * A monitor aktuális, összesített állapota. A Down állapot csak több
 * egymást követő hibás ellenőrzés után áll be (flapping elleni védelem).
 */
enum MonitorStatus: string
{
    case Pending = 'pending';
    case Up = 'up';
    case Degraded = 'degraded';
    case Down = 'down';

    public function label(): string
    {
        return __('monitoring.status.'.$this->value);
    }
}
