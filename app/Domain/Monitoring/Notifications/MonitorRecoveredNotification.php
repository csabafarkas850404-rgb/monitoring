<?php

namespace App\Domain\Monitoring\Notifications;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorIncident;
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
