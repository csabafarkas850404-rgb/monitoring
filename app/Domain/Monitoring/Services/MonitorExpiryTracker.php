<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Events\DomainExpiringSoon;
use App\Domain\Monitoring\Events\SslExpiringSoon;
use App\Domain\Monitoring\Models\Monitor;
use Carbon\CarbonImmutable;

/**
 * Az SSL- és domain-ellenőrzések eredményéből frissíti a monitor lejárati
 * dátumait, és a konfigurált küszöböknél (30/14/7/1 nap) EGYSZER eseményt
 * dob. Ha a lejárat későbbre tolódik (megújítás), az értesítések újraindulnak.
 */
class MonitorExpiryTracker
{
    public function recordSsl(Monitor $monitor, CheckOutcome $outcome): void
    {
        $this->record($monitor, $outcome, 'ssl_expires_at', 'ssl_notified_days', SslExpiringSoon::class);
    }

    public function recordDomain(Monitor $monitor, CheckOutcome $outcome): void
    {
        $this->record($monitor, $outcome, 'domain_expires_at', 'domain_notified_days', DomainExpiringSoon::class);
    }

    /**
     * @param  class-string<SslExpiringSoon|DomainExpiringSoon>  $event
     */
    private function record(Monitor $monitor, CheckOutcome $outcome, string $expiresColumn, string $notifiedColumn, string $event): void
    {
        $expiresAt = isset($outcome->details['expires_at']) ? CarbonImmutable::parse($outcome->details['expires_at']) : null;

        if ($expiresAt === null) {
            return;
        }

        $notified = $monitor->{$notifiedColumn} ?? [];
        $previous = $monitor->{$expiresColumn};

        // Megújítás: a lejárat érdemben későbbre tolódott, az értesítések újraindulnak.
        if ($previous !== null && $expiresAt->greaterThan($previous->addDay())) {
            $notified = [];
        }

        $daysLeft = (int) CarbonImmutable::now()->diffInDays($expiresAt, false);
        $due = array_values(array_filter(
            (array) config('monitoring.expiry_notify_days_before'),
            fn (int $threshold): bool => $daysLeft <= $threshold,
        ));

        $threshold = $due === [] ? null : min($due);
        $shouldNotify = $threshold !== null && ! in_array($threshold, $notified, true);

        if ($shouldNotify) {
            // A már elhagyott, nagyobb küszöböket is késznek jelöljük, hogy ne jöjjön 30/14/7 sorozat egyszerre.
            $notified = array_values(array_unique([...$notified, ...$due]));
        }

        $monitor->forceFill([$expiresColumn => $expiresAt, $notifiedColumn => $notified])->save();

        if ($shouldNotify) {
            $event::dispatch($monitor, $daysLeft, $threshold);
        }
    }
}
