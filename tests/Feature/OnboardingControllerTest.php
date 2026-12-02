<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithoutProfile(): User
    {
        return User::factory()->withoutProfile()->create(['name' => 'teszt.elek']);
    }

    /**
     * @return array<string, string>
     */
    private function validDetails(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Elek',
            'birthdate' => '1990-01-01',
        ], $overrides);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('onboarding.details'))->assertRedirect(route('login'));
        $this->post(route('onboarding.details.store'), $this->validDetails())->assertRedirect(route('login'));
    }

    public function test_the_details_page_asks_for_name_and_birthdate(): void
    {
        $this->actingAs($this->userWithoutProfile())->get(route('onboarding.details'))
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="birthdate"', false)
            ->assertDontSee('name="gender"', false);
    }

    public function test_storing_the_details_saves_the_name_and_creates_the_profile_then_goes_home(): void
    {
        $user = $this->userWithoutProfile();

        $this->actingAs($user)->post(route('onboarding.details.store'), $this->validDetails())
            ->assertRedirect(route('home'));

        $this->assertSame('Elek', $user->fresh()->name);
        $profile = $user->fresh()->profile;
        $this->assertSame('1990-01-01', $profile->birthdate->toDateString());
        $this->assertTrue($profile->hasPersonalDetails());
        $this->assertFalse($profile->hasAvatar());
        $this->assertTrue($profile->isComplete());
    }

    public function test_the_details_are_validated(): void
    {
        $user = $this->userWithoutProfile();

        $this->actingAs($user)->post(route('onboarding.details.store'), [])
            ->assertSessionHasErrors(['name', 'birthdate']);
        $this->post(route('onboarding.details.store'), $this->validDetails(['birthdate' => now()->subYears(17)->toDateString()]))
            ->assertSessionHasErrors('birthdate');

        $this->assertNull($user->fresh()->profile);
        $this->assertSame('teszt.elek', $user->fresh()->name);
    }

    public function test_the_details_cannot_be_overwritten_once_they_are_set(): void
    {
        $user = User::factory()->create();
        $originalBirthdate = $user->profile->birthdate->toDateString();

        $this->actingAs($user)->post(route('onboarding.details.store'), $this->validDetails([
            'name' => 'Masik',
            'birthdate' => '1980-05-05',
        ]))->assertRedirect(route('home'));

        $profile = $user->fresh()->profile;
        $this->assertSame($originalBirthdate, $profile->birthdate->toDateString());
        $this->assertNotSame('Masik', $user->fresh()->name);
    }

    public function test_the_details_page_moves_on_when_the_details_are_already_set(): void
    {
        $this->actingAs(User::factory()->create())->get(route('onboarding.details'))
            ->assertRedirect(route('home'));
    }

    public function test_a_user_without_a_profile_is_always_sent_to_the_details_step(): void
    {
        $user = $this->userWithoutProfile();

        foreach (['/home', '/subscription', '/payment'] as $uri) {
            $this->actingAs($user)->get($uri)->assertRedirect(route('onboarding.details'));
        }
    }

    public function test_the_cookie_consent_can_be_saved_during_the_onboarding(): void
    {
        $this->actingAs($this->userWithoutProfile())->post(route('cookie-consent.store'))
            ->assertOk();
    }
}
