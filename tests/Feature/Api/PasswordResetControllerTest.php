<?php

namespace Tests\Feature\Api;

use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordQueued;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * POST /api/v1/auth/password/forgot és /password/reset (App\Http\Controllers\
 * Api\PasswordResetController).
 */
class PasswordResetControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string NEW_PASSWORD = 'New-password-123';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function resetPayload(User $user, string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    // ---------- forgot ----------

    public function test_forgot_sends_the_reset_link_to_an_existing_account(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('status', 'password_reset_requested');

        Notification::assertSentTo($user, ResetPasswordQueued::class);
    }

    public function test_forgot_answers_identically_for_an_unknown_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email]);
        $unknown = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.com']);

        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentToTimes($user, ResetPasswordQueued::class, 1);
    }

    public function test_forgot_validates_the_email(): void
    {
        $this->postJson('/api/v1/auth/password/forgot', [])->assertJsonValidationErrors('email');
    }

    public function test_forgot_is_throttled_per_ip_like_the_web_route(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/password/forgot', ['email' => "ip{$i}@example.com"])->assertOk();
        }

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'ip6@example.com'])->assertTooManyRequests();
    }

    public function test_forgot_is_throttled_per_email_regardless_of_the_ip(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.2.{$i}"])
                ->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.99'])
            ->postJson('/api/v1/auth/password/forgot', ['email' => strtoupper($user->email)])
            ->assertTooManyRequests();
    }

    // ---------- reset ----------

    public function test_reset_changes_the_password_without_logging_in(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token));

        $response->assertOk()->assertJsonPath('status', 'password_reset');
        $this->assertArrayNotHasKey('access_token', $response->json());
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertNotNull($user->fresh()->sessions_invalidated_at);
        Notification::assertSentTo($user, PasswordChangedNotification::class);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])->assertOk();
    }

    public function test_reset_revokes_the_refresh_tokens(): void
    {
        $user = User::factory()->create();
        app(RefreshTokenService::class)->issue($user);
        $token = Password::broker()->createToken($user);
        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->count());

        // A visszavonást a PasswordReset esemény listenere végzi.
        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token))->assertOk();

        // A visszavonás a sor törlése (nincs revoked_at oszlop).
        $this->assertSame(0, RefreshToken::where('user_id', $user->id)->count());
    }

    public function test_reset_accepts_the_encrypted_email_of_the_link_instead_of_the_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $payload = $this->resetPayload($user, $token);
        unset($payload['email']);
        $payload['encrypted_email'] = Crypt::encryptString($user->email);

        $this->postJson('/api/v1/auth/password/reset', $payload)->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_reset_activates_an_unverified_account_and_removes_its_other_sign_in_methods(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token))->assertOk();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_reset_rejects_an_invalid_token_and_an_unknown_email_with_the_same_error(): void
    {
        $user = User::factory()->create();
        $original = $user->password;

        $bad = $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, 'invalid-token'));
        $unknown = $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, 'invalid-token', ['email' => 'nobody@example.com']));

        $bad->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertSame($bad->json(), $unknown->json());
        $this->assertSame($original, $user->fresh()->password);
    }

    public function test_reset_cannot_reuse_the_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token))->assertOk();
        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token))->assertJsonValidationErrors('token');
    }

    public function test_reset_validates_the_password(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token, ['password' => 'short', 'password_confirmation' => 'short']))
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, $token, ['password_confirmation' => 'Other-password-123']))
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/password/reset', [])->assertJsonValidationErrors(['token', 'email', 'password']);
    }

    public function test_reset_is_throttled_per_email_regardless_of_the_ip(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.3.{$i}"])
                ->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, 'invalid-token'))->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.99'])
            ->postJson('/api/v1/auth/password/reset', $this->resetPayload($user, 'invalid-token'))
            ->assertTooManyRequests();
    }
}
