<?php

namespace Tests\Feature\Api;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/onboarding és POST /api/v1/onboarding/details: a webes
 * OnboardingController megfelelői. A 2. lépés (profilkép) a ProfileControllerTest.
 */
class OnboardingControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    public function test_the_state_follows_the_steps(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $headers = $this->bearer($user);

        $this->getJson('/api/v1/onboarding', $headers)
            ->assertOk()
            ->assertJsonPath('data.step', 'details')
            ->assertJsonPath('data.has_personal_details', false)
            ->assertJsonPath('data.has_avatar', false)
            ->assertJsonPath('data.profile_complete', false)
            ->assertJsonPath('data.minimum_age', User::MINIMUM_AGE_YEARS)
            ->assertJsonPath('data.max_birthdate', now()->subYears(User::MINIMUM_AGE_YEARS)->toDateString());

        $user->profile()->create(['birthdate' => '1990-05-05']);
        $this->getJson('/api/v1/onboarding', $headers)->assertOk()->assertJsonPath('data.step', 'complete')->assertJsonPath('data.has_personal_details', true)->assertJsonPath('data.profile_complete', true);
    }

    public function test_it_stores_the_personal_details(): void
    {
        $user = User::factory()->withoutProfile()->create(['name' => 'Régi']);

        $this->postJson('/api/v1/onboarding/details', ['name' => 'Csaba', 'birthdate' => '1991-02-03'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.step', 'complete');

        $this->assertSame('Csaba', $user->fresh()->name);
        $profile = Profile::where('user_id', $user->id)->first();
        $this->assertSame('1991-02-03', $profile->birthdate->toDateString());
    }

    public function test_it_completes_an_existing_profile_row_without_a_birthdate(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $user->profile()->create(['avatar_path' => 'avatars/x.webp']);

        $this->postJson('/api/v1/onboarding/details', ['name' => 'Anna', 'birthdate' => '1993-03-03'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.step', 'complete');

        $this->assertDatabaseCount('profiles', 1);
    }

    public function test_the_second_submission_changes_nothing(): void
    {
        $user = User::factory()->create(['name' => 'Eredeti']);
        $before = $user->profile->birthdate->toDateString();

        $this->postJson('/api/v1/onboarding/details', ['name' => 'Más', 'birthdate' => '1980-01-01'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.step', 'complete');

        $this->assertSame('Eredeti', $user->fresh()->name);
        $this->assertSame($before, $user->profile->fresh()->birthdate->toDateString());
    }

    public function test_it_validates_the_details_and_the_minimum_age(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/onboarding/details', [], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'birthdate']);

        $this->postJson('/api/v1/onboarding/details', ['name' => 'Gyerek', 'birthdate' => now()->subYears(10)->toDateString()], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['birthdate']);
    }

    public function test_it_needs_a_token_and_an_activated_account(): void
    {
        $this->getJson('/api/v1/onboarding')->assertUnauthorized();
        $this->postJson('/api/v1/onboarding/details', [])->assertUnauthorized();

        $unverified = User::factory()->unverified()->withoutProfile()->create();
        $this->getJson('/api/v1/onboarding', $this->bearer($unverified))->assertForbidden()->assertJsonPath('error', 'email_not_verified');
    }

    public function test_the_feature_endpoints_stay_closed_until_the_onboarding_is_complete(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $headers = $this->bearer($user);

        $this->getJson('/api/v1/subscription', $headers)->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
        $this->getJson('/api/v1/notifications', $headers)->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
    }
}
