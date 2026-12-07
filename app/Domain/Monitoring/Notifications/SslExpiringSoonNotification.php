<?php

namespace App\Domain\Monitoring\Notifications;

use App\Domain\Monitoring\Models\Monitor;

/**
 * Az SSL-tanúsítvány lejárat közelében van (lásd SslExpiringSoon).
 */
class SslExpiringSoonNotification extends MonitorAlertNotification
{
    public function __construct(Monitor $monitor, public readonly int $daysLeft)
    {
        parent::__construct($monitor);
    }

    protected function key(): string
    {
        return 'ssl';
    }

    protected function replacements(string $locale): array
    {
        return [
            'days' => max(0, $this->daysLeft),
            'date' => $this->monitor->ssl_expires_at?->setTimezone(config('app.timezone'))->format('Y-m-d') ?? '',
        ];
    }
}
