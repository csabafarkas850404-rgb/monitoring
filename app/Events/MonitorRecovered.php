<?php

namespace App\Events;

use App\Models\Monitor;
use App\Models\MonitorIncident;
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
