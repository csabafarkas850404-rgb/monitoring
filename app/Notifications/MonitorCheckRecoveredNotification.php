<?php

namespace App\Notifications;

use App\Models\MonitorCheck;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Egy hibássá vált egyedi ellenőrzés újra rendben van (lásd MonitorCheckRecovered).
 */
class MonitorCheckRecoveredNotification extends MonitorAlertNotification
{
    public function __construct(public readonly MonitorCheck $check, public readonly CarbonImmutable $failingSince)
    {
        parent::__construct($check->monitor);
    }

    protected function key(): string
    {
        return 'check_recovered';
    }

    protected function lineKeys(): array
    {
        return ['duration'];
    }

    protected function replacements(string $locale): array
    {
        return [
            'check' => $this->check->name,
            'duration' => $this->failingSince->locale($locale)->diffForHumans(now(), ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => true]),
        ];
    }
}
