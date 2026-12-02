<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use App\Support\Cities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * App\Services\UserLocationService throttle-logikája - lásd
 * config/location.php a küszöbértékekhez. A "locations" Postgres kapcsolat
 * NEM ephemeral (a phpunit.xml-beli DB_CONNECTION=sqlite csak a default
 * kapcsolatra vonatkozik), ezért minden teszt végén takarítunk.
 */
class UserLocationServiceTest extends TestCase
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

    /**
     * A "locations" kapcsolat tesztben is a dev Postgres-re mutat - a
     * teszteknek a saját "_test" táblájukat kell használniuk (lásd
     * UsesTestScopedTable), különben a dev helyadatokat írnák/törölnék, és
     * egy közben beérkező dev heartbeat a discover-teszteket is elrontaná.
     */
    public function test_it_uses_a_test_only_table_on_the_shared_locations_database(): void
    {
        $this->assertSame('user_locations_test', (new UserLocation)->getTable());
        $this->assertTrue(Schema::connection('locations')->hasTable('user_locations_test'));
    }

    public function test_it_records_the_first_location_immediately(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);

        $updated = $service->recordLocation($user, 47.4979, 19.0402);

        $this->assertTrue($updated);
        $this->assertNotNull($location = UserLocation::find($user->id));
        $this->assertEqualsWithDelta(47.4979, $location->latitude, 0.0001);
        $this->assertEqualsWithDelta(19.0402, $location->longitude, 0.0001);
    }

    public function test_it_does_not_update_within_the_minimum_interval(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);

        $service->recordLocation($user, 47.4979, 19.0402);

        // Nagy elmozdulás (Budapest -> Bécs), de az 5 perces minimum
        // intervallum még nem telt le - nem szabad írnia.
        $updated = $service->recordLocation($user, 48.2082, 16.3738);

        $this->assertFalse($updated);
        $location = UserLocation::find($user->id);
        $this->assertEqualsWithDelta(47.4979, $location->latitude, 0.0001);
    }

    /**
     * A heartbeat-ek többsége (5 percen belül, vagy 1 km alatti elmozdulás)
     * a cache-ben tartott utolsó pont alapján dől el - Postgres nélkül.
     */
    public function test_a_heartbeat_within_the_interval_does_not_query_postgres(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);
        DB::connection('locations')->enableQueryLog();

        $updated = $service->recordLocation($user, 47.4988, 19.0402);

        $this->assertFalse($updated);
        $this->assertSame([], DB::connection('locations')->getQueryLog());
    }

    public function test_the_last_point_is_read_from_postgres_when_it_is_not_cached(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);
        Cache::flush();

        $updated = $service->recordLocation($user, 48.2082, 16.3738);

        $this->assertFalse($updated);
        $this->assertEqualsWithDelta(47.4979, UserLocation::find($user->id)->latitude, 0.0001);
    }

    public function test_clearing_the_location_lets_the_next_heartbeat_record_immediately(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);
        $service->clearLocation($user);

        $updated = $service->recordLocation($user, 47.4988, 19.0402);

        $this->assertTrue($updated);
        $this->assertNotNull(UserLocation::find($user->id));
    }

    /**
     * Ha a cache szerint volt rögzített pont, de a sor eltűnt a Postgresből
     * (pl. az adatbázis újraépítése után), a háttér-heartbeat a küszöbök
     * miatt nem ír - a Discover gombjáról induló (explicit) küldésnek viszont
     * ilyenkor is rögzítenie kell a helyzetet.
     */
    public function test_an_explicit_share_records_the_location_even_when_the_cache_is_stale(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);
        UserLocation::query()->delete();

        $this->assertFalse($service->recordLocation($user, 47.4979, 19.0402));
        $this->assertNull(UserLocation::find($user->id));

        $this->assertTrue($service->recordLocation($user, 47.4979, 19.0402, explicit: true));
        $this->assertNotNull(UserLocation::find($user->id));
    }

    public function test_an_explicit_share_still_respects_the_thresholds_when_a_point_exists(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);

        $this->assertFalse($service->recordLocation($user, 48.2082, 16.3738, explicit: true));
        $this->assertEqualsWithDelta(47.4979, UserLocation::find($user->id)->latitude, 0.0001);
    }

    public function test_it_does_not_update_after_the_interval_if_movement_is_below_threshold(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);

        $service->recordLocation($user, 47.4979, 19.0402);
        $this->travel(10)->minutes();

        // ~100m elmozdulás, jóval a config('location.min_update_distance_km') = 1km alatt.
        $updated = $service->recordLocation($user, 47.4988, 19.0402);

        $this->assertFalse($updated);
    }

    public function test_it_updates_after_the_interval_if_movement_exceeds_threshold(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);

        $service->recordLocation($user, 47.4979, 19.0402);
        $this->travel(10)->minutes();

        // Budapest -> Bécs, jóval a config('location.min_update_distance_km') = 1km felett.
        $updated = $service->recordLocation($user, 48.2082, 16.3738);

        $this->assertTrue($updated);
        $location = UserLocation::find($user->id);
        $this->assertEqualsWithDelta(48.2082, $location->latitude, 0.0001);
    }

    public function test_nearby_user_ids_excludes_the_caller_and_out_of_radius_users(): void
    {
        $caller = User::factory()->create();
        $nearby = User::factory()->create();
        $far = User::factory()->create();
        $service = app(UserLocationService::class);

        // Budapest (caller + nearby ~1km away), Bécs (far, ~215km).
        $service->recordLocation($caller, 47.4979, 19.0402);
        $service->recordLocation($nearby, 47.5050, 19.0450);
        $service->recordLocation($far, 48.2082, 16.3738);

        $ids = $service->nearbyUserIds($caller->id, 100, 2000);

        $this->assertContains($nearby->id, $ids);
        $this->assertNotContains($far->id, $ids);
        $this->assertNotContains($caller->id, $ids);
    }

    public function test_nearby_user_ids_returns_only_the_closest_users_up_to_the_limit(): void
    {
        $caller = User::factory()->create();
        $closest = User::factory()->create();
        $middle = User::factory()->create();
        $farthest = User::factory()->create();
        $service = app(UserLocationService::class);

        // Mindhárom Budapest 100 km-es körén belül: ~1 km, ~20 km, ~60 km.
        $service->recordLocation($caller, 47.4979, 19.0402);
        $service->recordLocation($farthest, 47.9025, 19.4867);
        $service->recordLocation($closest, 47.5050, 19.0450);
        $service->recordLocation($middle, 47.6000, 19.2500);

        $ids = $service->nearbyUserIds($caller->id, 100, 2);

        $this->assertSame([$closest->id, $middle->id], $ids);
    }

    public function test_nearby_user_ids_is_null_without_a_stored_location_of_the_caller(): void
    {
        $caller = User::factory()->create();
        $nearby = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($nearby, 47.5050, 19.0450);

        $this->assertNull($service->nearbyUserIds($caller->id, 100, 2000));
    }

    public function test_nearby_user_ids_is_empty_when_nobody_is_within_the_radius(): void
    {
        $caller = User::factory()->create();
        $far = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($caller, 47.4979, 19.0402);
        $service->recordLocation($far, 48.2082, 16.3738);

        $this->assertSame([], $service->nearbyUserIds($caller->id, 100, 2000));
    }

    public function test_nearby_user_ids_skips_stale_locations(): void
    {
        $caller = User::factory()->create();
        $stale = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($caller, 47.4979, 19.0402);
        $service->recordLocation($stale, 47.5050, 19.0450);
        UserLocation::where('user_id', $stale->id)->update([
            'updated_at' => now()->subDays(config('location.discover_max_location_age_days') + 1),
        ]);

        $ids = $service->nearbyUserIds($caller->id, 100, 2000);

        $this->assertNotContains($stale->id, $ids);
    }

    public function test_a_user_who_has_not_moved_is_kept_fresh_once_a_day(): void
    {
        $user = User::factory()->create();
        $service = app(UserLocationService::class);
        $service->recordLocation($user, 47.4979, 19.0402);
        $this->travel(25)->hours();

        // ~100m elmozdulás: a koordináta nem íródik, de az updated_at frissül.
        $updated = $service->recordLocation($user, 47.4988, 19.0402);

        $this->assertFalse($updated);
        $location = UserLocation::find($user->id);
        $this->assertEqualsWithDelta(47.4979, $location->latitude, 0.0001);
        $this->assertTrue($location->updated_at->gt(now()->subMinute()));
    }

    public function test_a_gps_heartbeat_does_not_overwrite_a_platinum_users_manual_location(): void
    {
        $user = $this->platinumUser();
        $service = app(UserLocationService::class);
        $service->setManualLocation($user, Cities::find(715429));
        $this->travel(10)->minutes();

        $this->assertFalse($service->recordLocation($user, 47.4979, 19.0402));

        $location = UserLocation::find($user->id);
        $this->assertTrue($location->is_manual);
        $this->assertSame(46.253, $location->latitude);
    }

    public function test_a_gps_heartbeat_replaces_the_manual_location_once_the_plan_no_longer_allows_it(): void
    {
        $user = $this->platinumUser();
        $service = app(UserLocationService::class);
        $service->setManualLocation($user, Cities::find(715429));
        $user->subscriptions()->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

        $this->assertTrue($service->recordLocation($user->fresh(), 47.4979, 19.0402));

        $location = UserLocation::find($user->id);
        $this->assertFalse($location->is_manual);
        $this->assertNull($location->manual_city_id);
        $this->assertSame(47.4979, $location->latitude);
    }

    public function test_a_manual_location_is_kept_fresh_for_the_discover_filter(): void
    {
        $user = $this->platinumUser();
        $service = app(UserLocationService::class);
        $service->setManualLocation($user, Cities::find(715429));
        $this->travel((int) config('location.freshness_touch_hours') + 1)->hours();

        $service->recordLocation($user, 47.4979, 19.0402);

        $this->assertTrue(UserLocation::find($user->id)->updated_at->isAfter(now()->subMinute()));
    }

    private function platinumUser(): User
    {
        config(['services.stripe.plans.platinum' => 'price_platinum_test']);
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_platinum_'.$user->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_platinum_test',
            'quantity' => 1,
        ]);

        return $user;
    }
}
