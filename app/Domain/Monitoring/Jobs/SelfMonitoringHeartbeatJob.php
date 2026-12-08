<?php

namespace App\Domain\Monitoring\Jobs;

use App\Domain\Monitoring\Services\SelfMonitor;
use App\Domain\Monitoring\Support\MonitoringQueues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Életjel a "checks" queue-n: percenként a scheduler küldi, a worker futtatja, és rögzíti, hogy mikor
 * kezdte el feldolgozni, illetve mennyit várt a sorban (a queue késése). Ha a worker leáll vagy a
 * sor torlódik, ez a job késik vagy elmarad, és a SelfMonitor jelzi.
 */
class SelfMonitoringHeartbeatJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $dispatchedAt)
    {
        $this->onQueue(MonitoringQueues::CHECKS);
    }

    public function handle(SelfMonitor $monitor): void
    {
        $monitor->recordWorkerBeat($this->dispatchedAt);
    }
}
