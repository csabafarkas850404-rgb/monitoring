<?php

namespace App\Console\Commands;

use App\Services\DailyStatsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Napi statisztika-pillanatkép kigyűjtése és mentése a daily_stats
 * táblába - lásd App\Services\DailyStatsService. `date` argumentum nélkül
 * tegnapot dolgozza fel (a nap csak éjfél után van "lezárva", ugyanaz a
 * megfontolás, mint az invoices:*-summary parancsoknál).
 */
class CollectDailyStatsCommand extends Command
{
    protected $signature = 'stats:collect-daily {date? : Y-m-d formátumú dátum, alapból tegnap}';

    protected $description = 'Egy nap statisztikai összesítőjének (regisztráció, bejelentkezés, fizetés pénznemenként, match, fiók-törlés) kigyűjtése és mentése a daily_stats táblába.';

    public function handle(DailyStatsService $service): int
    {
        $date = $this->argument('date') ? Carbon::parse($this->argument('date')) : now()->subDay();

        $stat = $service->collectForDate($date);

        $this->info("Napi statisztika elmentve: {$date->toDateString()} (id={$stat->id})");

        return self::SUCCESS;
    }
}
