<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Notifications\MonitorsPausedByPlanNotification;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Óránként fut: a csomag monitor-korlátján (csomaglefokozás, lejárt előfizetés) túli monitorokat
 * szünetelteti (az adat megmarad, a "paused_by_plan" jelöli), és egyszer értesíti a tulajdonost;
 * ha a csomag közben nőtt, a korláton belülre kerülő, csomag miatt szüneteltetett monitorokat
 * visszakapcsolja. A korláton belülinek az első N monitor számít (létrehozás szerint). A
 * felhasználó saját szüneteltetését sosem írja felül.
 */
class EnforceMonitorPlanLimitsCommand extends Command
{
    protected $signature = 'monitors:enforce-plan-limits';

    protected $description = 'A csomag korlátján túli monitorokat szünetelteti, a csomagváltás után újraindítja.';

    public function handle(MonitorPlanLimits $limits): int
    {
        $paused = 0;
        $resumed = 0;

        User::query()
            ->with('subscriptions')
            ->whereIn('id', Monitor::query()->select('user_id')->distinct())
            ->chunkById(200, function ($users) use ($limits, &$paused, &$resumed): void {
                foreach ($users as $user) {
                    $plan = $limits->plan($user);
                    $monitors = Monitor::query()->where('user_id', $user->id)->orderBy('id')->get();
                    $limit = $plan->monitorLimit();

                    $toPause = $monitors->slice($limit)->filter(fn (Monitor $monitor): bool => ! $monitor->is_paused);
                    foreach ($toPause as $monitor) {
                        $monitor->forceFill(['is_paused' => true, 'paused_by_plan' => true])->save();
                    }

                    $toResume = $monitors->take($limit)->filter(fn (Monitor $monitor): bool => $monitor->paused_by_plan);
                    foreach ($toResume as $monitor) {
                        $monitor->forceFill(['is_paused' => false, 'paused_by_plan' => false, 'next_check_at' => now()])->save();
                    }

                    if ($toPause->isNotEmpty()) {
                        $user->notify(new MonitorsPausedByPlanNotification($toPause->count(), $limit, $plan->label()));
                    }

                    $paused += $toPause->count();
                    $resumed += $toResume->count();
                }
            });

        $this->info("{$paused} monitor szüneteltetve, {$resumed} újraindítva.");

        return self::SUCCESS;
    }
}
