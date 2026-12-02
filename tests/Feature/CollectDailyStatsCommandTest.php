<?php

namespace Tests\Feature;

use App\Models\DailyStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A napi "stats:collect-daily" parancs - a metrikák kiszámítását a
 * DailyStatsServiceTest fedi le, itt csak azt, melyik napra fut.
 */
class CollectDailyStatsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_collects_yesterdays_statistics_by_default(): void
    {
        $this->travelTo('2026-09-10 10:00:00');
        User::factory()->create();
        $this->travelTo('2026-09-11 08:15:00');

        $this->artisan('stats:collect-daily')->assertSuccessful();

        $stat = DailyStat::where('date', '2026-09-10')->firstOrFail();
        $this->assertSame(1, $stat->new_registrations);
        $this->assertNull(DailyStat::where('date', '2026-09-11')->first());
    }

    public function test_it_collects_the_given_date(): void
    {
        $this->travelTo('2026-09-01 10:00:00');
        User::factory()->count(2)->create();
        $this->travelTo('2026-09-11 08:15:00');

        $this->artisan('stats:collect-daily', ['date' => '2026-09-01'])->assertSuccessful();

        $this->assertSame(2, DailyStat::where('date', '2026-09-01')->firstOrFail()->new_registrations);
    }

    /**
     * Újrafuttatáskor (pl. kézi pótlás) a meglévő napi sort frissíti, nem
     * hoz létre másodikat.
     */
    public function test_running_it_again_for_the_same_day_updates_the_existing_row(): void
    {
        $this->travelTo('2026-09-10 10:00:00');
        User::factory()->create();
        $this->travelTo('2026-09-11 08:15:00');
        $this->artisan('stats:collect-daily');
        $this->travelTo('2026-09-10 11:00:00');
        User::factory()->create();
        $this->travelTo('2026-09-11 09:00:00');

        $this->artisan('stats:collect-daily')->assertSuccessful();

        $this->assertSame(1, DailyStat::where('date', '2026-09-10')->count());
        $this->assertSame(2, DailyStat::where('date', '2026-09-10')->firstOrFail()->new_registrations);
    }
}
