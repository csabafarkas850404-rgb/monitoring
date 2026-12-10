<?php

namespace App\Events;

use App\Models\Monitor;
use App\Models\MonitorIncident;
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
