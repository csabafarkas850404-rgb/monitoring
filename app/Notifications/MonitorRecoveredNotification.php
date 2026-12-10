<?php

namespace App\Notifications;

use App\Models\Monitor;
use App\Models\MonitorIncident;
use Carbon\CarbonInterface;

/**
 * A leállott monitor újra elérhető (lásd MonitorRecovered).
 */
class MonitorRecoveredNotification extends MonitorAlertNotification
{
    public function __construct(Monitor $monitor, public readonly MonitorIncident $incident)
    {
        parent::__construct($monitor);
    }

    protected function key(): string
    {
        return 'recovered';
    }

    protected function lineKeys(): array
    {
        return ['duration'];
    }

    protected function replacements(string $locale): array
    {
        return [
            'duration' => $this->incident->started_at->locale($locale)->diffForHumans($this->incident->resolved_at, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => true]),
        ];
    }
}
