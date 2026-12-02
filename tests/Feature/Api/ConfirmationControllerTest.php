<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\IdentityConfirmationCodeNotification;
use App\Services\ApiConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * POST /api/v1/auth/confirm és /confirm/code (App\Http\Controllers\Api\
 * ConfirmationController), és a confirmation_token ellenőrzése a kényes
 * végpontokon (App\Http\Middleware\RequireApiConfirmation): a DELETE
 * /api/v1/account/phone szolgál mintaként.
 */
class ConfirmationControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private function passwordUser(): User
    {
        return User::factory()->create(['password' => Hash::make('Jelszo123!')]);
    }

    /**
     * Kódot kér a jelszó nélküli usernek, és visszaadja az e-mailben kapott kódot.
     */
    private function emailedCode(User $user, string $accessToken): string
    {
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm/code')->assertOk();

        $code = null;
        Notification::assertSentTo($user, IdentityConfirmationCodeNotification::class, function (IdentityConfirmationCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    // ---------- confirm: jelszó ----------

    public function test_a_user_with_a_password_confirms_with_the_password_and_gets_a_token(): void
    {
        $user = $this->passwordUser();

        $response = $this->withToken($this->accessTokenFor($user)['token'])->postJson('/api/v1/auth/confirm', ['password' => 'Jelszo123!']);

        $response->assertOk()
            ->assertJsonStructure(['confirmation_token', 'expires_in'])
            ->assertJsonPath('expires_in', 600)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(64, strlen($response->json('confirmation_token')));
    }

    public function test_a_wrong_or_missing_password_is_a_validation_error(): void
    {
        $accessToken = $this->accessTokenFor($this->passwordUser())['token'];

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => 'rossz'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password' => __('auth.password')]);
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => ['tomb']])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }

    public function test_an_email_code_does_not_replace_the_password_of_a_user_with_a_password(): void
    {
        Notification::fake();
        $user = $this->passwordUser();
        $accessToken = $this->accessTokenFor($user)['token'];

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm/code')->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_confirm_is_throttled_per_user(): void
    {
        $accessToken = $this->accessTokenFor($this->passwordUser())['token'];

        for ($i = 0; $i < 6; $i++) {
            $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => 'rossz'])->assertUnprocessable();
        }

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => 'Jelszo123!'])
            ->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
    }

    public function test_confirm_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/confirm', ['password' => 'x'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/confirm/code')->assertUnauthorized();
    }

    public function test_a_suspended_user_cannot_confirm(): void
    {
        $user = $this->passwordUser();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($this->accessTokenFor($user)['token'])->postJson('/api/v1/auth/confirm', ['password' => 'Jelszo123!'])
            ->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }

    /**
     * A webes password.* oldalakhoz hasonlóan a hiányos profil nem akadály.
     */
    public function test_a_user_with_an_incomplete_profile_can_confirm(): void
    {
        $user = User::factory()->withoutProfile()->create(['password' => Hash::make('Jelszo123!')]);

        $this->withToken($this->accessTokenFor($user)['token'])->postJson('/api/v1/auth/confirm', ['password' => 'Jelszo123!'])->assertOk();
    }

    // ---------- confirm: e-mailes kód ----------

    public function test_a_passwordless_user_confirms_with_the_emailed_code(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $accessToken = $this->accessTokenFor($user)['token'];

        $code = $this->emailedCode($user, $accessToken);

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $code])
            ->assertOk()->assertJsonStructure(['confirmation_token', 'expires_in']);
    }

    public function test_sending_the_code_again_waits_for_the_resend_interval(): void
    {
        Notification::fake();
        $accessToken = $this->accessTokenFor(User::factory()->withoutPassword()->create())['token'];
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm/code')
            ->assertOk()
            ->assertJsonPath('status', 'confirmation_code_sent')
            ->assertJsonStructure(['message', 'resend_after']);

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm/code')
            ->assertStatus(429)->assertJsonPath('error', 'resend_wait')->assertHeader('Retry-After');
        Notification::assertCount(1);
    }

    public function test_a_wrong_code_is_a_validation_error_and_the_code_is_used_only_once(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $accessToken = $this->accessTokenFor($user)['token'];
        $code = $this->emailedCode($user, $accessToken);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $wrongCode])
            ->assertUnprocessable()->assertJsonValidationErrors(['code' => __('auth.confirm_code.invalid')]);
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $code])->assertOk();
        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $code])->assertUnprocessable();
    }

    public function test_too_many_wrong_codes_lock_the_confirmation(): void
    {
        Notification::fake();
        config(['login.confirm_code.max_attempts' => 3]);
        $user = User::factory()->withoutPassword()->create();
        $accessToken = $this->accessTokenFor($user)['token'];
        $code = $this->emailedCode($user, $accessToken);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 3; $i++) {
            $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $wrongCode])->assertUnprocessable();
        }

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['code' => $code])
            ->assertStatus(429)->assertJsonPath('error', 'confirmation_locked')->assertHeader('Retry-After');
    }

    public function test_a_password_cannot_replace_the_code_of_a_passwordless_user(): void
    {
        $accessToken = $this->accessTokenFor(User::factory()->withoutPassword()->create())['token'];

        $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => 'barmi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['code']);
    }

    // ---------- a token ellenőrzése a kényes végpontokon ----------

    public function test_a_sensitive_endpoint_needs_a_confirmation_token(): void
    {
        $user = $this->passwordUser();
        $accessToken = $this->accessTokenFor($user)['token'];

        $this->withToken($accessToken)->deleteJson('/api/v1/account/phone')
            ->assertForbidden()
            ->assertJsonPath('error', 'confirmation_required')
            ->assertJsonPath('confirmation_method', 'password');
        $this->withToken($accessToken)->withHeader('X-Confirmation-Token', Str::random(64))->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
        $this->withToken($accessToken)->withHeader('X-Confirmation-Token', 'rovid')->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
    }

    public function test_the_missing_confirmation_names_the_email_code_for_a_passwordless_user(): void
    {
        $accessToken = $this->accessTokenFor(User::factory()->withoutPassword()->create())['token'];

        $this->withToken($accessToken)->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('confirmation_method', 'email_code');
    }

    public function test_the_issued_token_opens_the_sensitive_endpoint(): void
    {
        $user = $this->passwordUser();
        $accessToken = $this->accessTokenFor($user)['token'];
        $confirmationToken = $this->withToken($accessToken)->postJson('/api/v1/auth/confirm', ['password' => 'Jelszo123!'])->json('confirmation_token');

        // A kapun túljut (a user telefonszáma nélkül is van más belépési mód: 204).
        $this->withToken($accessToken)->withHeader('X-Confirmation-Token', $confirmationToken)->deleteJson('/api/v1/account/phone')->assertNoContent();
    }

    public function test_the_token_is_bound_to_the_login_session(): void
    {
        $user = $this->passwordUser();
        ['token' => $accessToken, 'sid' => $sessionId] = $this->accessTokenFor($user);
        $confirmationToken = app(ApiConfirmationService::class)->issue($user, $sessionId)['token'];

        // Ugyanaz a user, másik bejelentkezés (eszköz): a token nem jó.
        $otherDevice = $this->accessTokenFor($user)['token'];
        $this->withToken($otherDevice)->withHeader('X-Confirmation-Token', $confirmationToken)->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
        $this->withToken($accessToken)->withHeader('X-Confirmation-Token', $confirmationToken)->deleteJson('/api/v1/account/phone')->assertNoContent();
    }

    public function test_the_token_is_bound_to_the_user(): void
    {
        $user = $this->passwordUser();
        ['sid' => $sessionId] = $this->accessTokenFor($user);
        $confirmationToken = app(ApiConfirmationService::class)->issue($user, $sessionId)['token'];

        // Másik user, azonos sid-del sem használhatja.
        $other = $this->passwordUser();
        $otherAccessToken = $this->accessTokenFor($other, $sessionId)['token'];

        $this->withToken($otherAccessToken)->withHeader('X-Confirmation-Token', $confirmationToken)->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
    }

    public function test_the_token_expires(): void
    {
        config(['auth.jwt.confirmation_ttl_seconds' => 60]);
        $user = $this->passwordUser();
        $headers = $this->confirmedHeadersFor($user);

        $this->withHeaders($headers)->deleteJson('/api/v1/account/phone')->assertNoContent();

        $this->travel(61)->seconds();

        $this->withHeaders($headers)->deleteJson('/api/v1/account/phone')
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
    }

    public function test_a_sensitive_endpoint_still_needs_a_valid_access_token(): void
    {
        $headers = $this->confirmedHeadersFor($this->passwordUser());

        $this->withHeaders(['X-Confirmation-Token' => $headers['X-Confirmation-Token']])->deleteJson('/api/v1/account/phone')->assertUnauthorized();
    }
}
