<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * A 30 napja nem frissült helyadat törlése (App\Console\Commands\
 * PruneStaleLocationsCommand) - az aktív usert a heartbeat naponta frissíti.
 */
class PruneStaleLocationsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();

        parent::tearDown();
    }

    public function test_it_deletes_only_the_locations_not_refreshed_for_thirty_days(): void
    {
        $locations = app(UserLocationService::class);
        $inactive = User::factory()->create();
        $active = User::factory()->create();
        $locations->recordLocation($inactive, 47.4979, 19.0402);
        $locations->recordLocation($active, 47.5000, 19.0500);
        UserLocation::whereKey($inactive->id)->update(['updated_at' => now()->subDays(31)]);
        UserLocation::whereKey($active->id)->update(['updated_at' => now()->subDays(29)]);

        $this->artisan('locations:prune-stale')->assertSuccessful();

        $this->assertNull(UserLocation::find($inactive->id));
        $this->assertNotNull(UserLocation::find($active->id));
    }

    /**
     * A törölt user "legutóbb rögzített pont" cache-e sem maradhat meg -
     * különben a következő heartbeat a küszöbök miatt nem írná újra a sort.
     */
    public function test_a_returning_user_gets_a_location_again_after_the_pruning(): void
    {
        $locations = app(UserLocationService::class);
        $user = User::factory()->create();
        $locations->recordLocation($user, 47.4979, 19.0402);
        UserLocation::whereKey($user->id)->update(['updated_at' => now()->subDays(31)]);

        $this->artisan('locations:prune-stale')->assertSuccessful();
        $this->travel(10)->minutes();
        $locations->recordLocation($user, 47.4979, 19.0402);

        $this->assertNotNull(UserLocation::find($user->id));
    }
}
