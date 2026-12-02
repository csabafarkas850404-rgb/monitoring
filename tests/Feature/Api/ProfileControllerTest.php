<?php

namespace Tests\Feature\Api;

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
        $user->profile->forceFill(['birthdate' => '1995-04-03', 'avatar_path' => 'avatars/anna.webp'])->save();

        $this->getJson('/api/v1/profile', $this->bearer($user))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => 'Anna',
                'birthdate' => '1995-04-03',
                'avatar_url' => $user->profile->fresh()->avatarUrl(),
                'onboarding_step' => 'complete',
                'profile_complete' => true,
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
            ->assertJsonPath('data.birthdate_editable', true)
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

    public function test_it_sets_the_birthdate_while_it_is_missing(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => 'Béla', 'birthdate' => '1990-01-02'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.birthdate', '1990-01-02')
            ->assertJsonPath('data.onboarding_step', 'complete')
            ->assertJsonPath('data.birthdate_editable', false);

        $profile = Profile::where('user_id', $user->id)->first();
        $this->assertSame('1990-01-02', $profile->birthdate->toDateString());
    }

    public function test_a_name_only_update_does_not_create_an_empty_profile_row(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => 'Csak név'], $this->bearer($user))->assertOk();

        $this->assertDatabaseMissing('profiles', ['user_id' => $user->id]);
    }

    public function test_an_already_set_birthdate_cannot_be_changed_but_the_same_value_is_accepted(): void
    {
        $user = User::factory()->create();
        $user->profile->forceFill(['birthdate' => '1995-04-03'])->save();

        $this->patchJson('/api/v1/profile', ['birthdate' => '1990-01-01'], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['birthdate'])
            ->assertJsonPath('error', 'validation_failed');

        $this->patchJson('/api/v1/profile', ['birthdate' => '1995-04-03'], $this->bearer($user))->assertOk();
    }

    public function test_it_validates_the_fields(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->patchJson('/api/v1/profile', ['name' => '', 'birthdate' => now()->subYears(10)->toDateString()], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'birthdate']);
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

    public function test_it_uploads_an_avatar(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();

        $response = $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('avatar.jpg', 480, 480)], $this->bearer($user) + ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);

        $response->assertOk();
        $profile = $user->profile->fresh();
        $this->assertNotNull($profile->avatar_path);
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

    public function test_the_avatar_can_be_removed_and_removal_is_idempotent(): void
    {
        Storage::fake(Profile::AVATAR_DISK);
        $user = User::factory()->create();
        $user->profile->forceFill(['avatar_path' => 'avatars/x.webp'])->save();

        $this->deleteJson('/api/v1/profile/avatar', [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null);

        $this->deleteJson('/api/v1/profile/avatar', [], $this->bearer($user))->assertOk();
    }

    public function test_the_mutating_endpoints_reject_a_logged_out_token(): void
    {
        $user = User::factory()->create();
        ['token' => $token] = $this->accessTokenFor($user);
        app(AccessTokenBlacklist::class)->add(app(JwtService::class)->decode($token));

        $this->patchJson('/api/v1/profile', ['name' => 'X'], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    }
}
