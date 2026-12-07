<?php

namespace App\Domain\Monitoring\Events;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Egy leállott monitor újra elérhető: az incidens lezárult.
 */
class MonitorRecovered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Monitor $monitor,
        public readonly MonitorIncident $incident,
    ) {}
}
