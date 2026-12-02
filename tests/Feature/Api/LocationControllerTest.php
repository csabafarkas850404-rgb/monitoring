<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * POST /api/v1/location, GET /api/v1/location, GET /api/v1/location/cities és a
 * Platinum kézi helyzet (POST/DELETE /api/v1/location/manual): a webes
 * LocationController megfelelői.
 */
class LocationControllerTest extends TestCase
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

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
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

    public function test_it_records_the_submitted_coordinates(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/location', ['latitude' => 47.4979, 'longitude' => 19.0402], $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => ['updated' => true]]);

        $this->assertEqualsWithDelta(47.4979, UserLocation::find($user->id)->latitude, 0.0001);
    }

    public function test_a_second_submission_within_the_minimum_interval_is_a_no_op(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/location', ['latitude' => 47.4979, 'longitude' => 19.0402], $headers)->assertOk();
        $this->postJson('/api/v1/location', ['latitude' => 48.2082, 'longitude' => 16.3738], $headers)->assertOk()->assertJsonPath('data.updated', false);

        $this->assertEqualsWithDelta(47.4979, UserLocation::find($user->id)->latitude, 0.0001);
    }

    public function test_an_explicit_submission_rewrites_a_missing_row(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);
        $coordinates = ['latitude' => 47.4979, 'longitude' => 19.0402];

        $this->postJson('/api/v1/location', $coordinates, $headers)->assertOk();
        UserLocation::query()->delete();

        $this->postJson('/api/v1/location', $coordinates + ['explicit' => true], $headers)->assertOk()->assertJsonPath('data.updated', true);
        $this->assertNotNull(UserLocation::find($user->id));
    }

    public function test_it_validates_the_coordinates(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/location', [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        $this->postJson('/api/v1/location', ['latitude' => 120, 'longitude' => 19], $headers)->assertUnprocessable()->assertJsonValidationErrors(['latitude']);
        $this->postJson('/api/v1/location', ['latitude' => 47, 'longitude' => 190], $headers)->assertUnprocessable()->assertJsonValidationErrors(['longitude']);
    }

    public function test_the_location_can_be_sent_before_the_profile_is_finished(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->postJson('/api/v1/location', ['latitude' => 47.4979, 'longitude' => 19.0402], $this->bearer($user))->assertOk();
    }

    public function test_more_than_twelve_submissions_a_minute_are_throttled(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);
        $coordinates = ['latitude' => 47.4979, 'longitude' => 19.0402];

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->postJson('/api/v1/location', $coordinates, $headers)->assertOk();
        }

        $this->postJson('/api/v1/location', $coordinates, $headers)->assertTooManyRequests();
    }

    public function test_the_city_list_of_a_supported_country_is_returned_and_unsupported_ones_are_rejected(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->getJson('/api/v1/location/cities?country=HU', $headers)->assertOk()->assertJsonFragment(['id' => 715429, 'name' => 'Szeged']);
        $this->getJson('/api/v1/location/cities?country=CN', $headers)->assertUnprocessable()->assertJsonValidationErrors(['country']);
        $this->getJson('/api/v1/location/cities', $headers)->assertUnprocessable();
    }

    public function test_a_platinum_user_can_set_and_clear_a_manual_city(): void
    {
        $user = $this->platinumUser();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/location/manual', ['city_id' => 715429], $headers)
            ->assertOk()
            ->assertExactJson(['data' => ['manual_city' => ['id' => 715429, 'name' => 'Szeged', 'country' => 'HU'], 'manual_location_allowed' => true]]);
        $this->assertTrue(UserLocation::find($user->id)->is_manual);

        $this->getJson('/api/v1/location', $headers)->assertOk()->assertJsonPath('data.manual_city.id', 715429);

        $this->deleteJson('/api/v1/location/manual', [], $headers)->assertNoContent();
        $this->assertNull(UserLocation::find($user->id));
        $this->getJson('/api/v1/location', $headers)->assertOk()->assertJsonPath('data.manual_city', null)->assertJsonPath('data.manual_location_allowed', true);
    }

    public function test_a_user_without_the_plan_gets_a_plan_required_code_without_any_link(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/location/manual', ['city_id' => 715429], $this->bearer($user))
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-features.plan_required'), 'error' => 'plan_required']);

        $this->assertNull(UserLocation::find($user->id));
        $this->assertStringNotContainsString('http', $response->getContent());

        $this->getJson('/api/v1/location', $this->bearer($user))->assertOk()->assertJsonPath('data.manual_location_allowed', false);
    }

    public function test_an_unknown_city_is_a_validation_error(): void
    {
        $user = $this->platinumUser();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/location/manual', ['city_id' => 1], $headers)->assertUnprocessable()->assertJsonValidationErrors(['city_id']);
        $this->postJson('/api/v1/location/manual', [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['city_id']);
    }

    public function test_clearing_works_without_the_plan_and_for_a_gps_location_it_keeps_the_point(): void
    {
        $user = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);

        $this->deleteJson('/api/v1/location/manual', [], $this->bearer($user))->assertNoContent();

        $this->assertNotNull(UserLocation::find($user->id));
    }

    public function test_the_manual_endpoints_need_a_finished_profile_and_a_token(): void
    {
        $this->getJson('/api/v1/location')->assertUnauthorized();
        $this->getJson('/api/v1/location/cities?country=HU')->assertUnauthorized();
        $this->postJson('/api/v1/location/manual', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/location/manual')->assertUnauthorized();
        $this->postJson('/api/v1/location', [])->assertUnauthorized();

        $withoutProfile = User::factory()->withoutProfile()->create();
        $this->getJson('/api/v1/location/cities?country=HU', $this->bearer($withoutProfile))->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
    }
}
