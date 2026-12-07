<?php

namespace App\Domain\Monitoring\Jobs;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Domain\Monitoring\Support\MonitoringQueues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Egy monitor egyetlen ellenőrzési ciklusa a "checks" queue-n. Nem
 * próbálkozik újra (tries = 1): a következő ciklus úgyis jön, egy újrapróbált
 * hibás mérés pedig torzítaná az uptime-ot. Monitoronként egyedi, hogy egy
 * lassú ellenőrzés mellett ne fusson ugyanabból egy második példány.
 */
class RunMonitorCheckJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $monitorId)
    {
        $this->onQueue(MonitoringQueues::CHECKS);
    }

    public function uniqueId(): string
    {
        return (string) $this->monitorId;
    }

    public function handle(MonitorCheckRunner $runner): void
    {
        $monitor = Monitor::find($this->monitorId);

        if ($monitor !== null) {
            $runner->run($monitor);
        }
    }
}
