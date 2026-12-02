<?php

namespace Tests\Feature;

use App\Support\DataCenter;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * routes/console.php: a megosztott MySQL-t érintő feladatok csak a primary
 * régióban futnak (->when($primaryOnly)), a régiónkénti tárakat takarítók
 * minden régióban - lásd config/region-guard.php "primary_region".
 */
class ScheduledTasksRegionTest extends TestCase
{
    private function eventFor(string $command): Event
    {
        $this->app->make(Kernel::class)->bootstrap();
        $this->app->make(Kernel::class)->all();

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (str_contains((string) $event->command, "'{$command}'") || str_contains((string) $event->command, " {$command}")) {
                return $event;
            }
        }

        $this->fail("Nincs ilyen ütemezett feladat: {$command}");
    }

    public function test_primary_only_task_is_skipped_in_a_secondary_region_but_a_regional_one_runs(): void
    {
        Config::set('region-guard.region', 'US');
        Config::set('region-guard.primary_region', 'EU');

        $this->assertFalse($this->eventFor('users:delete-unverified')->filtersPass($this->app));
        $this->assertFalse($this->eventFor('invoices:reconcile')->filtersPass($this->app));
        $this->assertTrue($this->eventFor('locations:prune-stale')->filtersPass($this->app));
        $this->assertTrue($this->eventFor('audit-logs:flush-s3')->filtersPass($this->app));
    }

    public function test_primary_only_task_runs_in_the_primary_region(): void
    {
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.primary_region', 'EU');

        $this->assertTrue($this->eventFor('users:delete-unverified')->filtersPass($this->app));
        $this->assertTrue(DataCenter::isPrimary());
    }

    public function test_every_task_passes_in_a_single_region_deployment(): void
    {
        Config::set('region-guard.region', null);
        Config::set('region-guard.primary_region', null);

        $this->assertTrue($this->eventFor('users:delete-unverified')->filtersPass($this->app));
        $this->assertTrue($this->eventFor('locations:prune-stale')->filtersPass($this->app));
        $this->assertTrue(DataCenter::isPrimary());
    }

    public function test_region_without_a_configured_primary_counts_as_primary(): void
    {
        Config::set('region-guard.region', 'US');
        Config::set('region-guard.primary_region', null);

        $this->assertTrue(DataCenter::isPrimary());
    }
}
