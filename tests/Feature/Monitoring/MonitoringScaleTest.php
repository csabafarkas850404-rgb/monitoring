<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

/**
 * Méretezési védőháló a ROADMAP 6. fázis terheléses próbájához: 500 monitor percenkénti ütemezésnél.
 * Nem a hálózatot méri (az a monitors:load-test parancs dolga éles/staging környezetben), hanem azt,
 * hogy a kiküldő és az ellenőrző futás lekérdezésszáma monitorszámmal arányos és korlátos marad, vagyis
 * nincs N+1 és nincs lassulás a monitorok számával.
 */
class MonitoringScaleTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private const int MONITORS = 500;

    private const int USERS = 25;

    /**
     * @return list<Monitor>
     */
    private function seedDueMonitors(): array
    {
        $monitors = [];

        for ($u = 0; $u < self::USERS; $u++) {
            $user = $this->userOn(SubscriptionPlan::Platinum);
            // A factory egyedi domainnév-generátorának készlete véges: felhasználónként újraindítjuk.
            fake()->unique(true);

            for ($i = 0; $i < self::MONITORS / self::USERS; $i++) {
                $monitors[] = Monitor::factory()->for($user)->dueForCheck()->create(['name' => 'Monitor '.$u.'-'.$i, 'url' => 'http://example.com/'.$u.'-'.$i, 'check_interval_seconds' => 60]);
            }
        }

        return $monitors;
    }

    public function test_dispatching_500_due_monitors_needs_a_bounded_number_of_queries(): void
    {
        Queue::fake();
        $this->seedDueMonitors();

        DB::enableQueryLog();
        $this->artisan('monitors:dispatch-due')->expectsOutput(self::MONITORS.' ellenőrzés kiküldve.')->assertSuccessful();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        Queue::assertPushed(RunMonitorCheckJob::class, self::MONITORS);
        // Monitoronként egy feltételes UPDATE; a felhasználók és csomagjaik betöltése nem monitoronként történik.
        $this->assertLessThan(self::MONITORS * 2, $queries, "A kiküldés {$queries} lekérdezést használt.");
    }

    public function test_running_500_checks_uses_a_constant_number_of_queries_per_check(): void
    {
        Cache::flush();
        $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.216.34']]));
        Http::preventStrayRequests();
        Http::fake(['example.com/*' => Http::response('', 200)]);
        $monitors = $this->seedDueMonitors();
        $runner = app(MonitorCheckRunner::class);

        DB::enableQueryLog();
        $started = microtime(true);
        foreach ($monitors as $monitor) {
            $runner->run($monitor->fresh());
        }
        $seconds = microtime(true) - $started;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(self::MONITORS, MonitorCheckResult::query()->count());
        $perCheck = $queries / self::MONITORS;
        $this->assertLessThan(15, $perCheck, "Ellenőrzésenként {$perCheck} lekérdezés.");
        // Laza időkorlát: egy futó, hálózat nélküli ellenőrzés nem lehet másodperces nagyságrendű.
        $this->assertLessThan(60, $seconds, "500 ellenőrzés {$seconds} mp alatt futott le.");
    }
}
