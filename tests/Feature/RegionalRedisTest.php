<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserRegion;
use App\Support\RegionalRedis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RegionalRedisTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stays_on_the_local_connection_when_region_guard_is_not_configured(): void
    {
        Config::set('region-guard.region', null);
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'US', 'switched_at' => now()]);

        $this->assertSame('default', RegionalRedis::connectionFor($user->id, 'default'));
        $this->assertSame('pubsub', RegionalRedis::connectionFor($user->id, 'pubsub'));
    }

    public function test_it_stays_on_the_local_connection_when_the_target_user_is_in_the_same_region(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'EU', 'switched_at' => now()]);

        $this->assertSame('default', RegionalRedis::connectionFor($user->id, 'default'));
        $this->assertSame('pubsub', RegionalRedis::connectionFor($user->id, 'pubsub'));
    }

    public function test_it_stays_on_the_local_connection_when_the_target_users_region_is_unknown(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();

        $this->assertSame('default', RegionalRedis::connectionFor($user->id, 'default'));
    }

    public function test_it_switches_to_the_target_regions_connection_when_it_differs(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'US', 'switched_at' => now()]);

        $this->assertSame('region_us', RegionalRedis::connectionFor($user->id, 'default'));
        $this->assertSame('region_us_pubsub', RegionalRedis::connectionFor($user->id, 'pubsub'));
    }
}
