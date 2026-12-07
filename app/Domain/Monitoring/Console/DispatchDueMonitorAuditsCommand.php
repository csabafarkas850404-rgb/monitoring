<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Jobs\RunMonitorAuditJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Naponta fut: azoknak a nem szüneteltetett, URL-es monitoroknak küld
 * weboldal-audit jobot, amelyeknek az utolsó audit a tulajdonos csomagja
 * szerinti napnál régebbi (vagy még nem volt). A csomag szerinti gyakoriság
 * most a config('monitoring.audit_interval_days')-ból jön.
 */
class DispatchDueMonitorAuditsCommand extends Command
{
    protected $signature = 'monitors:audit-due';

    protected $description = 'Az esedékes monitorokhoz weboldal-audit jobot küld a checks queue-ra.';

    public function handle(): int
    {
        $dispatched = 0;
        $intervals = [];
        $now = CarbonImmutable::now();

        Monitor::query()
            ->where('is_paused', false)
            ->whereIn('type', [MonitorType::Http->value, MonitorType::Keyword->value])
            ->addSelect(['last_audit_at' => MonitorAudit::query()->select('ran_at')->whereColumn('monitor_id', 'monitors.id')->latest('ran_at')->limit(1)])
            ->chunkById(500, function ($monitors) use (&$dispatched, &$intervals, $now): void {
                foreach ($monitors as $monitor) {
                    $intervals[$monitor->user_id] ??= $this->intervalDaysFor($monitor->user_id);
                    $last = $monitor->getAttribute('last_audit_at');

                    if ($last === null || CarbonImmutable::parse($last)->addDays($intervals[$monitor->user_id])->lte($now)) {
                        RunMonitorAuditJob::dispatch($monitor->id);
                        $dispatched++;
                    }
                }
            });

        $this->info("{$dispatched} audit kiküldve.");

        return self::SUCCESS;
    }

    private function intervalDaysFor(int $userId): int
    {
        $user = User::find($userId);
        $plan = $user === null ? SubscriptionPlan::Free : SubscriptionPlan::cachedForUser($user);

        return max(1, (int) config('monitoring.audit_interval_days.'.$plan->value, 7));
    }
}
