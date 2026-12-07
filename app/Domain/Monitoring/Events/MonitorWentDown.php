<?php

namespace App\Domain\Monitoring\Events;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Egy monitor leállottnak minősült (a konfigurált számú egymást követő hibás ellenőrzés után), és megnyílt az incidens.
 */
class MonitorWentDown
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Monitor $monitor,
        public readonly MonitorIncident $incident,
    ) {}
}
