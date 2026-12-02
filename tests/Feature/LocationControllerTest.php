<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use App\Support\Cities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LocationControllerTest extends TestCase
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

    public function test_guest_cannot_submit_a_location(): void
    {
        $response = $this->postJson('/location', ['latitude' => 47.4979, 'longitude' => 19.0402]);

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_submit_a_location(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/location', [
            'latitude' => 47.4979,
            'longitude' => 19.0402,
        ]);

        $response->assertOk()->assertJson(['updated' => true]);
        $this->assertNotNull(UserLocation::find($user->id));
    }

    public function test_it_rejects_out_of_range_coordinates(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/location', [
            'latitude' => 120,
            'longitude' => 19.0402,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['latitude']);
    }

    public function test_it_requires_both_coordinates(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/location', []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_a_second_submission_within_the_minimum_interval_is_a_no_op(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/location', ['latitude' => 47.4979, 'longitude' => 19.0402]);
        $response = $this->actingAs($user)->postJson('/location', ['latitude' => 48.2082, 'longitude' => 16.3738]);

        $response->assertOk()->assertJson(['updated' => false]);
        $location = UserLocation::find($user->id);
        $this->assertEqualsWithDelta(47.4979, $location->latitude, 0.0001);
    }

    public function test_more_than_twelve_submissions_a_minute_are_throttled(): void
    {
        $user = User::factory()->create();
        $coordinates = ['latitude' => 47.4979, 'longitude' => 19.0402];

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->actingAs($user)->postJson('/location', $coordinates)->assertOk();
        }

        $this->actingAs($user)->postJson('/location', $coordinates)->assertTooManyRequests();
    }

    public function test_the_city_list_of_a_supported_country_is_returned(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/location/cities?country=HU');

        $response->assertOk()->assertJsonFragment(['id' => 715429, 'name' => 'Szeged']);
    }

    public function test_the_city_list_rejects_an_unsupported_country(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/location/cities?country=CN')->assertUnprocessable();
    }

    public function test_a_platinum_user_can_set_a_city_as_their_location(): void
    {
        $user = $this->platinumUser();

        $response = $this->actingAs($user)->post('/location/manual', ['city_id' => 715429]);

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', __('account.manual_location_saved', ['city' => 'Szeged']));
        $location = UserLocation::find($user->id);
        $this->assertTrue($location->is_manual);
        $this->assertSame(715429, $location->manual_city_id);
        $this->assertSame([46.253, 20.1482], [$location->latitude, $location->longitude]);
    }

    public function test_a_non_platinum_user_cannot_set_a_city_as_their_location(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/location/manual', ['city_id' => 715429])->assertForbidden();
        $this->assertNull(UserLocation::find($user->id));
    }

    public function test_an_unknown_city_is_rejected(): void
    {
        $user = $this->platinumUser();

        $response = $this->actingAs($user)->post('/location/manual', ['city_id' => 1]);

        $response->assertSessionHasErrors(['city_id' => __('account.manual_location_invalid_city')]);
        $this->assertNull(UserLocation::find($user->id));
    }

    public function test_resetting_removes_the_manual_location(): void
    {
        $user = $this->platinumUser();
        app(UserLocationService::class)->setManualLocation($user, Cities::find(715429));

        $response = $this->actingAs($user)->delete('/location/manual');

        $response->assertRedirect(route('notifications.index'));
        $this->assertNull(UserLocation::find($user->id));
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
