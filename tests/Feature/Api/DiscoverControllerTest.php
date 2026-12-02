<?php

namespace Tests\Feature\Api;

use App\Enums\LookingFor;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\LikeQuotaService;
use App\Services\UserLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/discover és a szűrő (GET/PUT /api/v1/discover/filter): a webes
 * DiscoverController megfelelői, ugyanazzal a DiscoverService-szel.
 */
class DiscoverControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    public function test_a_user_without_a_location_gets_an_empty_list_and_the_location_required_flag(): void
    {
        $user = User::factory()->create();
        app(UserLocationService::class)->recordLocation(User::factory()->create(), 47.4979, 19.0402);

        $this->getJson('/api/v1/discover', $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => [
                'location_required' => true,
                'like_quota' => app(LikeQuotaService::class)->snapshot($user),
            ]]);
    }

    public function test_it_lists_the_nearby_candidates_with_the_like_quota(): void
    {
        $user = User::factory()->create();
        $near = User::factory()->create(['name' => 'Közeli']);
        $far = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($near, 47.5000, 19.0450);
        app(UserLocationService::class)->recordLocation($far, 40.4168, -3.7038);

        $response = $this->getJson('/api/v1/discover', $this->bearer($user))->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.0.name', 'Közeli')
            ->assertJsonPath('data.0.avatar_url', $near->profile->avatarUrl())
            ->assertJsonPath('meta.location_required', false)
            ->assertJsonPath('meta.like_quota.limit', 50)
            ->assertJsonPath('meta.like_quota.used', 0)
            ->assertJsonPath('meta.like_quota.remaining', 50);
    }

    public function test_it_returns_the_same_candidates_as_the_web_endpoint(): void
    {
        $user = User::factory()->create();
        $near = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($near, 47.5000, 19.0450);

        $web = $this->actingAs($user)->getJson('/discover/list')->json('users');
        $api = $this->getJson('/api/v1/discover', $this->bearer($user))->json('data');

        $this->assertSame($web, $api);
    }

    public function test_liked_users_are_not_listed_again(): void
    {
        $user = User::factory()->create();
        $near = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($near, 47.5000, 19.0450);

        $this->postJson("/api/v1/matches/{$near->id}", [], $this->bearer($user))->assertOk();

        $this->getJson('/api/v1/discover', $this->bearer($user))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.like_quota.used', 1);
    }

    public function test_the_filter_has_defaults_until_it_is_saved(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/discover/filter', $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => [
                'set' => true,
                'looking_for' => 'both',
                'age_min' => 18,
                'age_max' => 99,
                'distance_max' => Profile::filterDistanceMax(),
                'bounds' => ['age_min' => 18, 'age_max' => 99, 'distance_max' => Profile::filterDistanceMax()],
            ]]);

        $withoutFilter = User::factory()->create();
        $withoutFilter->profile->forceFill(['looking_for' => null])->save();
        $this->getJson('/api/v1/discover/filter', $this->bearer($withoutFilter))->assertOk()->assertJsonPath('data.set', false)->assertJsonPath('data.looking_for', null);
    }

    public function test_it_saves_the_filter_and_stores_the_edge_values_as_no_limit(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->putJson('/api/v1/discover/filter', ['looking_for' => 'female', 'age_min' => 25, 'age_max' => 40, 'distance_max' => 30], $headers)
            ->assertOk()
            ->assertJsonPath('data.looking_for', 'female')
            ->assertJsonPath('data.age_min', 25)
            ->assertJsonPath('data.age_max', 40)
            ->assertJsonPath('data.distance_max', 30);

        $profile = $user->profile->fresh();
        $this->assertSame(LookingFor::Female, $profile->looking_for);
        $this->assertSame(25, $profile->discover_age_min);

        $this->putJson('/api/v1/discover/filter', ['looking_for' => 'both', 'age_min' => 18, 'age_max' => 99, 'distance_max' => Profile::filterDistanceMax()], $headers)->assertOk();

        $profile = $user->profile->fresh();
        $this->assertNull($profile->discover_age_min);
        $this->assertNull($profile->discover_age_max);
        $this->assertNull($profile->discover_distance_max_km);
        $this->getJson('/api/v1/discover/filter', $headers)->assertJsonPath('data.age_min', 18)->assertJsonPath('data.age_max', 99);
    }

    public function test_it_validates_the_filter(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->putJson('/api/v1/discover/filter', [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['looking_for', 'age_min', 'age_max', 'distance_max']);
        $this->putJson('/api/v1/discover/filter', ['looking_for' => 'male', 'age_min' => 40, 'age_max' => 30, 'distance_max' => 10], $headers)->assertUnprocessable()->assertJsonValidationErrors(['age_max']);
        $this->putJson('/api/v1/discover/filter', ['looking_for' => 'male', 'age_min' => 20, 'age_max' => 30, 'distance_max' => Profile::filterDistanceMax() + 1], $headers)->assertUnprocessable()->assertJsonValidationErrors(['distance_max']);
    }

    public function test_the_filter_changes_the_candidates(): void
    {
        $user = User::factory()->create();
        $near = User::factory()->create();
        $near->profile->forceFill(['gender' => 'male'])->save();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($near, 47.5000, 19.0450);

        $this->putJson('/api/v1/discover/filter', ['looking_for' => 'female', 'age_min' => 18, 'age_max' => 99, 'distance_max' => 50], $this->bearer($user))->assertOk();

        $this->getJson('/api/v1/discover', $this->bearer($user))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_endpoints_need_a_token_and_a_finished_profile(): void
    {
        $this->getJson('/api/v1/discover')->assertUnauthorized();
        $this->getJson('/api/v1/discover/filter')->assertUnauthorized();
        $this->putJson('/api/v1/discover/filter', [])->assertUnauthorized();

        $withoutProfile = User::factory()->withoutProfile()->create();
        $this->getJson('/api/v1/discover', $this->bearer($withoutProfile))->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
        $this->putJson('/api/v1/discover/filter', [], $this->bearer($withoutProfile))->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
    }

    public function test_the_discover_list_is_throttled_like_the_web_route(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson('/api/v1/discover', $headers)->assertOk();
        }

        $this->getJson('/api/v1/discover', $headers)->assertTooManyRequests()->assertJsonPath('error', 'too_many_requests');
    }
}
