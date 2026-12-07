<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Models\MonitorDailyStat;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Naponta fut: a nyers méréseket a tulajdonos csomagja szerinti napnál
 * (csomagonként a SubscriptionPlan::resultRetentionDays())) régebbről törli, a napi
 * aggregátumokat pedig a config('monitoring.daily_stats_retention_days')
 * után. A törlés kötegekben megy, hogy ne zárolja hosszan a táblát. A
 * monitors:aggregate-daily után kell futnia.
 */
class PruneMonitorResultsCommand extends Command
{
    private const int BATCH_SIZE = 5000;

    protected $signature = 'monitors:prune-results';

    protected $description = 'Törli a csomag szerinti megőrzésnél régebbi nyers méréseket és az elavult napi aggregátumokat.';

    public function handle(): int
    {
        $results = 0;

        User::query()
            ->with('subscriptions')
            ->whereIn('id', Monitor::withTrashed()->select('user_id')->distinct())
            ->chunkById(200, function ($users) use (&$results): void {
                foreach ($users as $user) {
                    $results += $this->pruneResultsOf($user);
                }
            });

        $stats = MonitorDailyStat::query()
            ->where('date', '<', CarbonImmutable::today()->subDays((int) config('monitoring.daily_stats_retention_days'))->toDateString())
            ->delete();

        $this->info("{$results} nyers mérés és {$stats} napi aggregátum törölve.");

        return self::SUCCESS;
    }

    private function pruneResultsOf(User $user): int
    {
        $days = SubscriptionPlan::cachedForUser($user)->resultRetentionDays();
        $cutoff = CarbonImmutable::now()->subDays($days);
        $deletedTotal = 0;

        do {
            $deleted = MonitorCheckResult::query()
                ->whereIn('monitor_id', Monitor::withTrashed()->where('user_id', $user->id)->select('id'))
                ->where('checked_at', '<', $cutoff)
                ->limit(self::BATCH_SIZE)
                ->delete();
            $deletedTotal += $deleted;
        } while ($deleted === self::BATCH_SIZE);

        return $deletedTotal;
    }
}
