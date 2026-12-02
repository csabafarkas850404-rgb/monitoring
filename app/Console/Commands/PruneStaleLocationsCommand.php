<?php

namespace App\Console\Commands;

use App\Services\UserLocationService;
use Illuminate\Console\Command;

/**
 * A tárolt GPS-koordináta személyes adat: egy inaktív user utolsó pozíciója
 * korábban örökre megmaradt. Az aktív user sorát a heartbeat legalább
 * naponta frissíti (a kézzel választott helyzetét is, lásd
 * UserLocationService::recordLocation() / touchIfStale()), így az N napja
 * nem frissült sor N napja inaktív usert jelent - a Discover úgyis kiszűri
 * (discover_max_location_age_days). A user a következő belépéskor az első
 * heartbeattel újra beírja a helyzetét.
 */
class PruneStaleLocationsCommand extends Command
{
    protected $signature = 'locations:prune-stale
        {--days= : Ennél régebben frissült helyadat törlése (alapértelmezett: config("location.retention_days"))}';

    protected $description = 'Törli az N napja nem frissült (inaktív userekhez tartozó) helyadatot.';

    public function handle(UserLocationService $locations): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) config('location.retention_days');

        if ($days <= 0) {
            $this->error('A megőrzési időnek pozitívnak kell lennie.');

            return self::FAILURE;
        }

        $deleted = $locations->pruneStale($days);

        $this->info("{$deleted} db, {$days} napja nem frissült helyadat törölve.");

        return self::SUCCESS;
    }
}
