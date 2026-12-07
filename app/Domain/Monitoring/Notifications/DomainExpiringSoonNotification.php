<?php

namespace App\Domain\Monitoring\Notifications;

use App\Domain\Monitoring\Models\Monitor;

/**
 * A domain lejárat közelében van (lásd DomainExpiringSoon).
 */
class DomainExpiringSoonNotification extends MonitorAlertNotification
{
    public function __construct(Monitor $monitor, public readonly int $daysLeft)
    {
        parent::__construct($monitor);
    }

    protected function key(): string
    {
        return 'domain';
    }

    protected function replacements(string $locale): array
    {
        return [
            'days' => max(0, $this->daysLeft),
            'date' => $this->monitor->domain_expires_at?->setTimezone(config('app.timezone'))->format('Y-m-d') ?? '',
        ];
    }
}
