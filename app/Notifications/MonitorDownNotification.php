<?php

namespace App\Notifications;

use App\Models\Monitor;
use App\Models\MonitorIncident;
use App\Support\MonitorErrorPresenter;

/**
 * A monitor leállottnak minősült (lásd MonitorWentDown).
 */
class MonitorDownNotification extends MonitorAlertNotification
{
    public function __construct(Monitor $monitor, public readonly MonitorIncident $incident)
    {
        parent::__construct($monitor);
    }

    protected function key(): string
    {
        return 'down';
    }

    protected function lineKeys(): array
    {
        return ['cause', 'since'];
    }

    protected function replacements(string $locale): array
    {
        return [
            'cause' => app(MonitorErrorPresenter::class)->describe($this->incident->last_error, $locale),
            'time' => $this->incident->started_at->setTimezone(config('monitoring.timezone'))->format('Y-m-d H:i T'),
        ];
    }
}
