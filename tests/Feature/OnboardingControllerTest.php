<?php

namespace Tests\Feature;

use App\Enums\IllustratedAvatar;
use App\Models\Profile;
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

    private function userWithoutAvatar(): User
    {
        $user = User::factory()->withoutProfile()->create();
        Profile::factory()->for($user)->withoutAvatar()->create();

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function validDetails(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Elek',
            'birthdate' => '1990-01-01',
            'gender' => 'male',
        ], $overrides);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('onboarding.details'))->assertRedirect(route('login'));
        $this->get(route('onboarding.avatar'))->assertRedirect(route('login'));
        $this->post(route('onboarding.details.store'), $this->validDetails())->assertRedirect(route('login'));
    }

    public function test_the_details_page_asks_for_name_birthdate_and_gender(): void
    {
        $this->actingAs($this->userWithoutProfile())->get(route('onboarding.details'))
            ->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="birthdate"', false)
            ->assertSee('name="gender"', false);
    }

    public function test_storing_the_details_saves_the_name_and_creates_the_profile_then_moves_on_to_the_avatar_step(): void
    {
        $user = $this->userWithoutProfile();

        $this->actingAs($user)->post(route('onboarding.details.store'), $this->validDetails(['gender' => 'female']))
            ->assertRedirect(route('onboarding.avatar'));

        $this->assertSame('Elek', $user->fresh()->name);
        $profile = $user->fresh()->profile;
        $this->assertSame('female', $profile->gender->value);
        $this->assertSame('1990-01-01', $profile->birthdate->toDateString());
        $this->assertTrue($profile->hasPersonalDetails());
        $this->assertFalse($profile->hasAvatar());
        $this->assertFalse($profile->isComplete());
    }

    public function test_the_details_are_validated(): void
    {
        $user = $this->userWithoutProfile();

        $this->actingAs($user)->post(route('onboarding.details.store'), [])
            ->assertSessionHasErrors(['name', 'birthdate', 'gender']);
        $this->post(route('onboarding.details.store'), $this->validDetails(['gender' => 'other']))
            ->assertSessionHasErrors('gender');
        $this->post(route('onboarding.details.store'), $this->validDetails(['birthdate' => now()->subYears(17)->toDateString()]))
            ->assertSessionHasErrors('birthdate');

        $this->assertNull($user->fresh()->profile);
        $this->assertSame('teszt.elek', $user->fresh()->name);
    }

    public function test_the_details_cannot_be_overwritten_once_they_are_set(): void
    {
        $user = $this->userWithoutAvatar();
        $originalGender = $user->profile->gender;
        $originalBirthdate = $user->profile->birthdate->toDateString();

        $this->actingAs($user)->post(route('onboarding.details.store'), $this->validDetails([
            'name' => 'Masik',
            'gender' => $originalGender->value === 'male' ? 'female' : 'male',
            'birthdate' => '1980-05-05',
        ]))->assertRedirect(route('onboarding.avatar'));

        $profile = $user->fresh()->profile;
        $this->assertSame($originalGender, $profile->gender);
        $this->assertSame($originalBirthdate, $profile->birthdate->toDateString());
        $this->assertNotSame('Masik', $user->fresh()->name);
    }

    public function test_the_details_page_moves_on_when_the_details_are_already_set(): void
    {
        $this->actingAs($this->userWithoutAvatar())->get(route('onboarding.details'))
            ->assertRedirect(route('onboarding.avatar'));
    }

    public function test_the_avatar_page_requires_the_details_first(): void
    {
        $this->actingAs($this->userWithoutProfile())->get(route('onboarding.avatar'))
            ->assertRedirect(route('onboarding.details'));
    }

    public function test_the_avatar_page_offers_the_avatar_picker_without_a_remove_button_and_a_disabled_continue_link(): void
    {
        $this->actingAs($this->userWithoutAvatar())->get(route('onboarding.avatar'))
            ->assertOk()
            ->assertSee('id="avatar-cropper"', false)
            ->assertSee('data-illustrated-avatar', false)
            ->assertDontSee('data-remove-avatar', false)
            ->assertSee('data-enable-on-avatar', false);
    }

    public function test_the_avatar_page_redirects_home_once_an_avatar_is_chosen(): void
    {
        $this->actingAs(User::factory()->create())->get(route('onboarding.avatar'))
            ->assertRedirect(route('home'));
    }

    public function test_a_user_without_a_profile_is_always_sent_to_the_details_step(): void
    {
        $user = $this->userWithoutProfile();

        foreach (['/home', '/discover', '/chat'] as $uri) {
            $this->actingAs($user)->get($uri)->assertRedirect(route('onboarding.details'));
        }
    }

    public function test_a_user_without_an_avatar_is_always_sent_to_the_avatar_step(): void
    {
        $user = $this->userWithoutAvatar();

        foreach (['/home', '/discover'] as $uri) {
            $this->actingAs($user)->get($uri)->assertRedirect(route('onboarding.avatar'));
        }
    }

    /**
     * Az onboarding képválasztója a /profile oldal mentő végpontjait hívja -
     * ezeken át kell engednie a kapunak, és a kép elmentése után a user
     * szabadon mozoghat.
     */
    public function test_choosing_an_illustrated_avatar_completes_the_onboarding(): void
    {
        $user = $this->userWithoutAvatar();

        $this->actingAs($user)->postJson(route('profile.avatar.illustrated'), ['key' => IllustratedAvatar::Male1->value])
            ->assertOk()
            ->assertJsonStructure(['avatarUrl']);

        $this->assertTrue($user->fresh()->profile->isComplete());
        $this->get('/home')->assertOk();
    }

    public function test_the_cookie_consent_can_be_saved_during_the_onboarding(): void
    {
        $this->actingAs($this->userWithoutProfile())->post(route('cookie-consent.store'))
            ->assertOk();
    }
}
