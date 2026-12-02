<?php

namespace Tests\Feature\RegionGuard;

use App\Models\User;
use App\Models\UserRegion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RegionSwitchCooldownTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_a_noop_when_no_region_is_configured_for_this_deployment(): void
    {
        Config::set('region-guard.region', null);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $this->assertDatabaseCount('user_regions', 0);
    }

    public function test_first_authenticated_request_records_the_current_region_without_blocking(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $this->assertDatabaseHas('user_regions', [
            'user_id' => $user->id,
            'region_code' => 'EU',
        ]);
    }

    public function test_repeated_requests_from_the_same_region_are_not_blocked_and_do_not_rewrite_the_row(): void
    {
        $this->freezeTime();
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $this->assertDatabaseHas('user_regions', [
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subDay(),
        ]);
    }

    public function test_switching_region_before_the_cooldown_elapsed_is_blocked_and_does_not_update_the_row(): void
    {
        Config::set('region-guard.region', 'US');
        Config::set('region-guard.cooldown_minutes', 180);
        $user = User::factory()->create();
        $switchedAt = now()->subHour();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => $switchedAt,
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertRedirect(route('region-guard.blocked'));
        $this->assertDatabaseHas('user_regions', [
            'user_id' => $user->id,
            'region_code' => 'EU',
        ]);
    }

    public function test_the_users_original_region_stays_fully_usable_while_blocked_elsewhere(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
    }

    public function test_switching_region_after_the_cooldown_elapsed_is_allowed_and_updates_the_row(): void
    {
        Config::set('region-guard.region', 'US');
        Config::set('region-guard.cooldown_minutes', 180);
        $user = User::factory()->create();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subHours(4),
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $this->assertDatabaseHas('user_regions', [
            'user_id' => $user->id,
            'region_code' => 'US',
        ]);
    }

    public function test_a_blocked_user_can_still_reach_the_blocked_page_and_log_out(): void
    {
        Config::set('region-guard.region', 'US');
        Config::set('region-guard.cooldown_minutes', 180);
        $user = User::factory()->create();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subHour(),
        ]);

        $this->actingAs($user)->get(route('region-guard.blocked'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect('/');
    }

    public function test_visiting_the_blocked_page_when_not_actually_blocked_redirects_home(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::create([
            'user_id' => $user->id,
            'region_code' => 'EU',
            'switched_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->get(route('region-guard.blocked'));

        $response->assertRedirect(route('home'));
    }
}
