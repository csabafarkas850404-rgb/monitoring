<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Percenként fut: minden esedékes (next_check_at lejárt vagy még nincs),
 * nem szüneteltetett monitorhoz ellenőrző jobot küld a "checks" queue-ra, és
 * előre lépteti a next_check_at-et (kis jitterrel, hogy ne egyszerre menjen
 * minden kérés). A léptetés atomi (feltételes UPDATE), így több szerveren
 * sem megy ki kétszer ugyanaz az ellenőrzés.
 */
class DispatchDueMonitorChecksCommand extends Command
{
    protected $signature = 'monitors:dispatch-due';

    protected $description = 'Az esedékes monitorokhoz ellenőrző jobot küld a checks queue-ra.';

    public function handle(): int
    {
        $dispatched = 0;

        Monitor::query()
            ->where('is_paused', false)
            ->where(fn (Builder $query) => $this->due($query))
            ->chunkById(500, function ($monitors) use (&$dispatched): void {
                foreach ($monitors as $monitor) {
                    $claimed = Monitor::query()
                        ->whereKey($monitor->id)
                        ->where('is_paused', false)
                        ->where(fn (Builder $query) => $this->due($query))
                        ->update(['next_check_at' => now()->addSeconds($monitor->check_interval_seconds + $this->jitterSeconds($monitor->check_interval_seconds))]);

                    if ($claimed === 1) {
                        RunMonitorCheckJob::dispatch($monitor->id);
                        $dispatched++;
                    }
                }
            });

        $this->info("{$dispatched} ellenőrzés kiküldve.");

        return self::SUCCESS;
    }

    /**
     * @param  Builder<Monitor>  $query
     */
    private function due(Builder $query): void
    {
        $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', now());
    }

    private function jitterSeconds(int $intervalSeconds): int
    {
        return random_int(0, max(1, min(10, intdiv($intervalSeconds, 10))));
    }
}
