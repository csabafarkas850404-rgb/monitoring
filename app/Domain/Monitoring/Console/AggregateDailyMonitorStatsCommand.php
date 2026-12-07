<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Services\DailyStatsAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Naponta fut (hajnalban): az előző nap nyers méréseiből napi aggregátumot
 * készít. A --date=YYYY-MM-DD kapcsolóval egy tetszőleges nap (újra)számolható.
 */
class AggregateDailyMonitorStatsCommand extends Command
{
    protected $signature = 'monitors:aggregate-daily {--date= : A nap (YYYY-MM-DD), alapból tegnap}';

    protected $description = 'A monitorok egy napjának nyers méréseiből napi aggregátumot (uptime, válaszidő) készít.';

    public function handle(DailyStatsAggregator $aggregator): int
    {
        try {
            $date = $this->option('date') ? CarbonImmutable::parse((string) $this->option('date')) : CarbonImmutable::yesterday();
        } catch (Throwable) {
            $this->error('Érvénytelen dátum, a várt formátum: YYYY-MM-DD.');

            return self::FAILURE;
        }

        $count = $aggregator->aggregate($date);

        $this->info("{$date->toDateString()}: {$count} monitor aggregátuma elkészült.");

        return self::SUCCESS;
    }
}
