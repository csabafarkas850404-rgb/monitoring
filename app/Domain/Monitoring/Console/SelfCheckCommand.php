<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Jobs\SelfMonitoringHeartbeatJob;
use App\Domain\Monitoring\Notifications\SelfMonitoringAlertNotification;
use App\Domain\Monitoring\Services\SelfMonitor;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Percenként fut a schedulerből: rögzíti a scheduler életjelét, életjel-jobot küld a "checks" queue-ra
 * (a worker futása és a queue késése ebből látszik), majd kiértékeli az állapotot. Hiba esetén a
 * superadminokat e-mailben értesíti (első hibánál azonnal, a tartós hibánál 30 percenként újra),
 * a helyreálláskor egyszer. Ha maga a scheduler áll le, ezt a parancs nem látja: erre való a
 * külső szolgáltatás által figyelt /health/monitoring végpont.
 */
class SelfCheckCommand extends Command
{
    protected $signature = 'monitors:self-check';

    protected $description = 'A monitoring saját életjele: scheduler, worker, queue-késés; hibánál értesíti a superadminokat.';

    private const string ALERT_KEY = 'monitoring:self:last_alert';

    private const int REPEAT_SECONDS = 1800;

    public function handle(SelfMonitor $monitor): int
    {
        $monitor->recordSchedulerBeat();
        SelfMonitoringHeartbeatJob::dispatch(now()->getTimestamp());

        $status = $monitor->status();
        $lastAlert = Cache::get(self::ALERT_KEY);

        if ($status['healthy']) {
            if ($lastAlert !== null) {
                Cache::forget(self::ALERT_KEY);
                $this->notifyAdmins(new SelfMonitoringAlertNotification([]));
                $this->info('Helyreállt, értesítés kiküldve.');
            }

            return self::SUCCESS;
        }

        $this->warn('Hiba: '.implode(', ', $status['problems']));

        if (! is_int($lastAlert) || now()->getTimestamp() - $lastAlert >= self::REPEAT_SECONDS) {
            Cache::put(self::ALERT_KEY, now()->getTimestamp(), 86400);
            $this->notifyAdmins(new SelfMonitoringAlertNotification($status['problems'], ['queue_lag' => $status['queue_lag'], 'overdue_monitors' => $status['overdue_monitors']]));
        }

        return self::SUCCESS;
    }

    private function notifyAdmins(SelfMonitoringAlertNotification $notification): void
    {
        User::query()->where('role', Role::Superadmin)->each(fn (User $admin) => $admin->notify($notification));
    }
}
