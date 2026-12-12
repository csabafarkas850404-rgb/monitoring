<?php

namespace App\Notifications;

use App\Models\MonitorCheck;
use App\Support\MonitorErrorPresenter;

/**
 * Egy egyedi ellenőrzés (a weboldal saját állapot-végpontja) hibássá vált (lásd MonitorCheckWentDown).
 */
class MonitorCheckDownNotification extends MonitorAlertNotification
{
    public function __construct(public readonly MonitorCheck $check)
    {
        parent::__construct($check->monitor);
    }

    protected function key(): string
    {
        return 'check_down';
    }

    protected function lineKeys(): array
    {
        return ['cause', 'since'];
    }

    protected function replacements(string $locale): array
    {
        return [
            'check' => $this->check->name,
            'cause' => app(MonitorErrorPresenter::class)->describe($this->check->last_error, $locale),
            'time' => ($this->check->failing_since ?? now())->setTimezone($this->displayTimezone())->format('Y-m-d H:i T'),
        ];
    }
}
