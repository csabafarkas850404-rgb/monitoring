<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Models\Monitor;

/**
 * A monitorra mutató linkek egy helyen. Amíg nincs monitor-részletoldal
 * (ROADMAP 2.3), az értesítések a kezdőlapra vezetnek.
 */
class MonitorLinks
{
    public static function show(Monitor $monitor): string
    {
        return route('home');
    }
}
