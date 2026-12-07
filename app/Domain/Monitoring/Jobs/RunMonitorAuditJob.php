<?php

namespace App\Domain\Monitoring\Jobs;

use App\Domain\Monitoring\Audit\MonitorAuditRunner;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\MonitoringQueues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Egy monitor weboldal-auditja a "checks" queue-n. Nem próbálkozik újra (a
 * következő audit úgyis jön), monitoronként egyedi, és a sok link miatt
 * hosszabb időkorlátot kap, mint az elérhetőségi ellenőrzés.
 */
class RunMonitorAuditJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 1000;

    public function __construct(public readonly int $monitorId)
    {
        $this->onQueue(MonitoringQueues::CHECKS);
    }

    public function uniqueId(): string
    {
        return 'audit-'.$this->monitorId;
    }

    public function handle(MonitorAuditRunner $runner): void
    {
        $monitor = Monitor::find($this->monitorId);

        if ($monitor !== null && ! $monitor->is_paused) {
            $runner->run($monitor);
        }
    }
}
