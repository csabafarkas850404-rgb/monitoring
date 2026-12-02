<?php

namespace Tests\Feature\Api;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccessTokenBlacklist;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET/PATCH /api/v1/profile és a profilkép végpontjai (/profile/avatar*): a
 * webes ProfileController megfelelői, ugyanazzal a service-logikával.
 */
class ProfileControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    public function test_it_returns_the_own_profile(): void
    {
        $user = User::factory()->create(['name' => 'Anna']);
        $user->profile->forceFill(['gender' => Gender::Female, 'birthdate' => '1995-04-03', 'illustrated_avatar_key' => IllustratedAvatar::Female2])->save();

        $this->getJson('/api/v1/profile', $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => 'Anna',
                'gender' => 'female',
                'birthdate' => '1995-04-03',
                'looking_for' => 'both',
                'avatar_url' => asset('images/avatars/female-2.svg'),
                'illustrated_avatar_key' => 'female-2',
                'onboarding_step' => 'complete',
                'profile_complete' => true,
                'gender_editable' => false,
                'birthdate_editable' => false,
            ]]);
    }

    public function test_the_profile_is_available_without_a_finished_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->getJson('/api/v1/profile', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.onboarding_step', 'details')
            ->assertJsonPath('data.profile_complete', false)
            ->assertJsonPath('data.gender_editable', true)
            ->assertJsonPath('data.avatar_url', null);
    }

    public function test_it_requires_an_access_token_and_an_activated_account(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized()->assertJsonPath('error', 'token_missing');

        $unverified = User::factory()->unverified()->create();
        $this->getJson('/api/v1/profile', $this->bearer($unverified))->assertForbidden()->assertJsonPath('error', 'email_not_verified');
    }

    public function test_a_suspended_user_is_rejected(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/v1/profile', $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }

    public function test_it_updates_the_name_only(): void
    {
        $user = User::factory()->create(['name' => 'Régi']);

        $this->patchJson('/api/v1/profile', ['name' => 'Új név'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.name', 'Új név');

        $this->assertSame('Új név', $user->fresh()->name);
    }

    public function test_it_sets_the_gender_and_birthdate_while_they_are_missing(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => 'Béla', 'gender' => 'male', 'birthdate' => '1990-01-02'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.gender', 'male')
            ->assertJsonPath('data.birthdate', '1990-01-02')
            ->assertJsonPath('data.onboarding_step', 'avatar')
            ->assertJsonPath('data.gender_editable', false);

        $profile = Profile::where('user_id', $user->id)->first();
        $this->assertSame(Gender::Male, $profile->gender);
    }

    public function test_a_name_only_update_does_not_create_an_empty_profile_row(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => 'Csak név'], $this->bearer($user))->assertOk();

        $this->assertDatabaseMissing('profiles', ['user_id' => $user->id]);
    }

    public function test_an_already_set_gender_and_birthdate_cannot_be_changed_but_the_same_value_is_accepted(): void
    {
        $user = User::factory()->create();
        $user->profile->forceFill(['gender' => Gender::Female, 'birthdate' => '1995-04-03'])->save();

        $this->patchJson('/api/v1/profile', ['gender' => 'male', 'birthdate' => '1990-01-01'], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gender', 'birthdate'])
            ->assertJsonPath('error', 'validation_failed');

        $this->patchJson('/api/v1/profile', ['gender' => 'female', 'birthdate' => '1995-04-03'], $this->bearer($user))->assertOk();
        $this->assertSame(Gender::Female, $user->profile->fresh()->gender);
    }

    public function test_it_validates_the_fields(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => '', 'gender' => 'robot', 'birthdate' => now()->subYears(10)->toDateString()], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'gender', 'birthdate']);
    }

    public function test_profile_updates_are_throttled_like_the_web_route(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->patchJson('/api/v1/profile', ['name' => 'Név'], $headers)->assertOk();
        }

        $this->patchJson('/api/v1/profile', ['name' => 'Név'], $headers)->assertTooManyRequests();
    }

    public function test_it_uploads_an_avatar_and_replaces_the_illustrated_one(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();

        $response = $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('avatar.jpg', 480, 480)], $this->bearer($user) + ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);

        $response->assertOk()->assertJsonPath('data.illustrated_avatar_key', null);
        $profile = $user->profile->fresh();
        $this->assertNotNull($profile->avatar_path);
        $this->assertNull($profile->illustrated_avatar_key);
        Storage::disk(Profile::AVATAR_DISK)->assertExists($profile->avatar_path);
        $this->assertSame($profile->avatarUrl(), $response->json('data.avatar_url'));
    }

    public function test_the_avatar_upload_validates_the_file(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();
        $headers = $this->bearer($user) + ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'];

        $this->post('/api/v1/profile/avatar', [], $headers)->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('huge.png', 2049, 100)], $headers)->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], $headers)->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
    }

    public function test_an_undecodable_image_is_a_field_error(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();
        $broken = UploadedFile::fake()->createWithContent('broken.jpg', 'not really an image');

        $this->post('/api/v1/profile/avatar', ['avatar' => $broken], $this->bearer($user) + ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['avatar']);
    }

    public function test_it_selects_an_illustrated_avatar_and_removes_the_avatar(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();

        $this->postJson('/api/v1/profile/avatar/illustrated', ['key' => 'female-cheeky-dark-7'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.illustrated_avatar_key', 'female-cheeky-dark-7')
            ->assertJsonPath('data.avatar_url', asset('images/avatars/female-cheeky-dark-7.svg'));

        $this->deleteJson('/api/v1/profile/avatar', [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null)
            ->assertJsonPath('data.onboarding_step', 'avatar')
            ->assertJsonPath('data.profile_complete', false);

        // Idempotens
        $this->deleteJson('/api/v1/profile/avatar', [], $this->bearer($user))->assertOk();
    }

    public function test_selecting_an_unknown_illustrated_avatar_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/profile/avatar/illustrated', ['key' => 'nope'], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['key']);
    }

    public function test_the_avatar_endpoints_work_without_a_finished_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->postJson('/api/v1/profile/avatar/illustrated', ['key' => 'male-1'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.illustrated_avatar_key', 'male-1');
    }

    public function test_the_avatar_catalog_defaults_to_the_users_gender_and_can_be_filtered(): void
    {
        $user = User::factory()->create();
        $user->profile->forceFill(['gender' => Gender::Female])->save();

        $own = $this->getJson('/api/v1/profile/avatars', $this->bearer($user))->assertOk();
        $this->assertNotEmpty($own->json('data'));
        $this->assertSame(['female'], array_values(array_unique(array_column($own->json('data'), 'gender'))));
        $this->assertContains('cheeky', array_column($own->json('data'), 'group'));
        $own->assertJsonFragment(['key' => 'female-1', 'url' => asset('images/avatars/female-1.svg'), 'gender' => 'female', 'group' => 'classic']);

        $male = $this->getJson('/api/v1/profile/avatars?gender=male', $this->bearer($user))->assertOk();
        $this->assertSame(['male'], array_values(array_unique(array_column($male->json('data'), 'gender'))));

        $withoutProfile = User::factory()->withoutProfile()->create();
        $all = $this->getJson('/api/v1/profile/avatars', $this->bearer($withoutProfile))->assertOk();
        $this->assertCount(count(IllustratedAvatar::cases()), $all->json('data'));

        $this->getJson('/api/v1/profile/avatars?gender=x', $this->bearer($user))->assertUnprocessable();
    }

    public function test_the_mutating_endpoints_reject_a_logged_out_token(): void
    {
        $user = User::factory()->create();
        ['token' => $token] = $this->accessTokenFor($user);
        app(AccessTokenBlacklist::class)->add(app(JwtService::class)->decode($token));

        $this->patchJson('/api/v1/profile', ['name' => 'X'], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
