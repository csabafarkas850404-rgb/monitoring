<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserRegion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * UserRegion::cached() korábban a teljes Eloquent modellt cache-elte
 * (Cache::remember(..., fn () => self::where(...)->first())) - egy valódi
 * (pl. redis) store-on ez unserialize()-kor allowed_classes nélkül
 * __PHP_Incomplete_Class-szá silányulna vissza (lásd App\Models\User::
 * findCached() docblockja az itt is követett mintáért). Ez a teszt azt
 * ellenőrzi, hogy a cache-be kizárólag nyers attribútum-tömb kerül, és
 * hogy abból a modell hitelesen visszaépíthető.
 */
class UserRegionCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_stores_plain_attributes_not_a_model_instance(): void
    {
        $user = User::factory()->create();
        UserRegion::recordRegion($user->id, 'eu-hu');

        UserRegion::cached($user->id);

        $cached = Cache::get(UserRegion::cacheKey($user->id));

        $this->assertIsArray($cached);
        $this->assertSame('eu-hu', $cached['region_code']);
    }

    public function test_cached_returns_a_hydrated_model_on_a_cache_hit(): void
    {
        $user = User::factory()->create();
        UserRegion::recordRegion($user->id, 'eu-de');

        UserRegion::cached($user->id);
        $userRegion = UserRegion::cached($user->id);

        $this->assertInstanceOf(UserRegion::class, $userRegion);
        $this->assertTrue($userRegion->exists);
        $this->assertSame('eu-de', $userRegion->region_code);
        $this->assertNotNull($userRegion->switched_at);
    }

    public function test_cached_value_survives_a_class_less_unserialize_round_trip(): void
    {
        $user = User::factory()->create();
        UserRegion::recordRegion($user->id, 'na-us');

        UserRegion::cached($user->id);

        $cached = Cache::get(UserRegion::cacheKey($user->id));

        // Ezt szimulálja, amit egy redis/database cache store belsőleg csinál -
        // ha itt egy objektum menne át, __PHP_Incomplete_Class jönne vissza.
        $roundTripped = unserialize(serialize($cached), ['allowed_classes' => false]);

        $this->assertIsArray($roundTripped);
        $this->assertSame('na-us', $roundTripped['region_code']);
    }

    /**
     * A "nincs sor" eredmény is cache-elődik (különben egy régió nélküli
     * user minden hívása SQL lenne) - a régió rögzítése után viszont látszania
     * kell.
     */
    public function test_cached_remembers_a_missing_region_until_one_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->assertNull(UserRegion::cached($user->id));
        $this->assertFalse(Cache::get(UserRegion::cacheKey($user->id)));

        UserRegion::recordRegion($user->id, 'eu-hu');

        $this->assertSame('eu-hu', UserRegion::cached($user->id)->region_code);
    }

    public function test_cached_many_returns_every_users_region_keyed_by_user_id(): void
    {
        $cachedUser = User::factory()->create();
        $uncachedUser = User::factory()->create();
        $userWithoutRegion = User::factory()->create();
        UserRegion::recordRegion($cachedUser->id, 'eu-hu');
        UserRegion::recordRegion($uncachedUser->id, 'na-us');
        UserRegion::cached($cachedUser->id);

        $regions = UserRegion::cachedMany([$cachedUser->id, $uncachedUser->id, $userWithoutRegion->id]);

        $this->assertSame('eu-hu', $regions[$cachedUser->id]->region_code);
        $this->assertSame('na-us', $regions[$uncachedUser->id]->region_code);
        $this->assertNull($regions[$userWithoutRegion->id]);
    }

    public function test_record_region_inserts_the_row_when_the_caller_knows_it_is_missing(): void
    {
        $user = User::factory()->create();

        $userRegion = UserRegion::recordRegion($user->id, 'eu-hu', rowIsMissing: true);

        $this->assertTrue($userRegion->wasRecentlyCreated);
        $this->assertDatabaseHas('user_regions', ['user_id' => $user->id, 'region_code' => 'eu-hu']);
    }

    public function test_record_region_updates_an_existing_row_even_when_the_caller_thought_it_was_missing(): void
    {
        $user = User::factory()->create();
        UserRegion::recordRegion($user->id, 'eu-hu');

        UserRegion::recordRegion($user->id, 'na-us', rowIsMissing: true);

        $this->assertDatabaseCount('user_regions', 1);
        $this->assertDatabaseHas('user_regions', ['user_id' => $user->id, 'region_code' => 'na-us']);
    }
}
