<?php

namespace Tests\Feature\Api;

use App\Exceptions\AppleTokenRevocationException;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\PasswordChangedNotification;
use App\Services\ApiConfirmationService;
use App\Services\RefreshTokenService;
use App\Services\Social\AppleAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * PATCH /api/v1/account/email, POST /account/email/confirm, DELETE
 * /account/email/pending, PATCH /account/password, GET /account/social és
 * DELETE /account/social/{id}: a webes AccountController megfelelői, közös
 * szolgáltatások mögött, a megerősítést (api.confirmed) kérő végpontokkal.
 */
class AccountSecurityControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    /**
     * A kiküldött megerősítő levél linkjének paraméterei.
     *
     * @return array{id: string, hash: string, expires: string, signature: string}
     */
    private function emailChangeLinkParameters(): array
    {
        $url = null;

        Notification::assertSentOnDemand(ConfirmEmailChangeNotification::class, function (ConfirmEmailChangeNotification $notification) use (&$url): bool {
            $url = $notification->confirmationUrl;

            return true;
        });

        $path = explode('/', parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return ['id' => $path[array_search('confirm', $path, true) + 1], 'hash' => end($path), 'expires' => $query['expires'], 'signature' => $query['signature']];
    }

    // ---------- e-mail-csere ----------

    public function test_the_account_endpoints_require_a_token(): void
    {
        $this->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])->assertUnauthorized();
        $this->postJson('/api/v1/account/email/confirm')->assertUnauthorized();
        $this->deleteJson('/api/v1/account/email/pending')->assertUnauthorized();
        $this->patchJson('/api/v1/account/password', ['password' => 'Uj-Jelszo-123!'])->assertUnauthorized();
        $this->getJson('/api/v1/account/social')->assertUnauthorized();
        $this->deleteJson('/api/v1/account/social/1')->assertUnauthorized();
    }

    public function test_changing_the_email_needs_a_fresh_confirmation(): void
    {
        $user = User::factory()->create();

        $this->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'], $this->bearer($user))
            ->assertForbidden()
            ->assertJsonPath('error', 'confirmation_required');

        $this->assertNull($user->fresh()->pending_email);
    }

    public function test_an_email_change_is_requested_and_confirmed_with_the_link_parameters(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'regi@example.com']);

        $this->withHeaders($this->confirmedHeadersFor($user))
            ->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])
            ->assertOk()
            ->assertJsonPath('status', 'email_change_requested');

        $this->assertSame('uj@example.com', $user->fresh()->pending_email);
        $this->assertSame('regi@example.com', $user->fresh()->email);

        $parameters = $this->emailChangeLinkParameters();

        $this->postJson('/api/v1/account/email/confirm', $parameters, $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('status', 'email_changed');

        $user->refresh();
        $this->assertSame('uj@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
        Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($notification, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'regi@example.com');
    }

    public function test_requesting_the_same_pending_address_again_does_not_send_another_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])->assertOk();
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])->assertOk();

        Notification::assertSentOnDemandTimes(ConfirmEmailChangeNotification::class, 1);
    }

    public function test_the_new_email_must_be_valid_and_free(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => $other->email])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'nem-cim'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_confirmation_link_of_another_account_or_with_a_bad_signature_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $intruder = User::factory()->create();
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])->assertOk();
        $parameters = $this->emailChangeLinkParameters();

        $this->postJson('/api/v1/account/email/confirm', $parameters, $this->bearer($intruder))
            ->assertForbidden()->assertJsonPath('error', 'invalid_email_change_link');
        $this->postJson('/api/v1/account/email/confirm', [...$parameters, 'signature' => str_repeat('a', 64)], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'invalid_email_change_link');
        $this->postJson('/api/v1/account/email/confirm', ['id' => $parameters['id']], $this->bearer($user))
            ->assertUnprocessable();

        $this->assertSame('uj@example.com', $user->fresh()->pending_email);
    }

    public function test_an_expired_confirmation_link_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'uj@example.com'])->assertOk();
        $parameters = $this->emailChangeLinkParameters();

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/account/email/confirm', $parameters, $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'invalid_email_change_link');
    }

    public function test_an_address_taken_in_the_meantime_ends_the_pending_change_with_a_conflict(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/email', ['email' => 'foglalt@example.com'])->assertOk();
        $parameters = $this->emailChangeLinkParameters();
        User::factory()->create(['email' => 'foglalt@example.com']);

        $this->postJson('/api/v1/account/email/confirm', $parameters, $this->bearer($user))
            ->assertStatus(409)->assertJsonPath('error', 'email_change_taken');

        $this->assertNull($user->fresh()->pending_email);
        $this->assertNotSame('foglalt@example.com', $user->fresh()->email);
    }

    public function test_a_pending_email_change_can_be_cancelled(): void
    {
        $user = User::factory()->create(['pending_email' => 'uj@example.com']);

        $this->deleteJson('/api/v1/account/email/pending', [], $this->bearer($user))->assertNoContent();
        $this->assertNull($user->fresh()->pending_email);
        $this->deleteJson('/api/v1/account/email/pending', [], $this->bearer($user))->assertNoContent();
    }

    // ---------- jelszócsere ----------

    public function test_changing_the_password_needs_a_fresh_confirmation(): void
    {
        $user = User::factory()->create();

        $this->patchJson('/api/v1/account/password', ['password' => 'Uj-Jelszo-123!'], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
    }

    public function test_a_password_change_signs_out_the_other_devices_but_not_the_current_one(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $otherDevice = app(RefreshTokenService::class)->issue($user);
        $thisDevice = app(RefreshTokenService::class)->issue($user);
        // Az access token sid-je a cserét végző eszköz refresh-családja.
        ['token' => $accessToken, 'sid' => $sid] = $this->accessTokenFor($user, $thisDevice->familyId);
        $headers = [
            'Authorization' => 'Bearer '.$accessToken,
            'X-Confirmation-Token' => app(ApiConfirmationService::class)->issue($user, $sid)['token'],
        ];

        $this->withHeaders($headers)->patchJson('/api/v1/account/password', ['password' => 'Uj-Jelszo-123!'])
            ->assertOk()->assertJsonPath('status', 'password_updated');

        $this->assertTrue(Hash::check('Uj-Jelszo-123!', $user->fresh()->password));
        $this->assertFalse(RefreshToken::where('family_id', $otherDevice->familyId)->exists());
        $this->assertTrue(RefreshToken::where('family_id', $thisDevice->familyId)->exists());
        $this->assertNotNull($user->fresh()->sessions_invalidated_at);
        Notification::assertSentTo($user, PasswordChangedNotification::class);
    }

    public function test_the_first_password_of_a_passwordless_account_is_set_without_signing_anyone_out(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => null]);
        $device = app(RefreshTokenService::class)->issue($user);

        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/password', ['password' => 'Uj-Jelszo-123!'])
            ->assertOk()->assertJsonPath('status', 'password_set');

        $this->assertTrue(Hash::check('Uj-Jelszo-123!', $user->fresh()->password));
        $this->assertTrue(RefreshToken::where('family_id', $device->familyId)->exists());
        Notification::assertSentTo($user, PasswordChangedNotification::class, fn (PasswordChangedNotification $notification): bool => $notification->firstPassword);
    }

    public function test_a_weak_or_missing_password_is_a_validation_error(): void
    {
        $user = User::factory()->create();

        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/password', ['password' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/password', [])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_setting_the_same_password_again_changes_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => 'Regi-Jelszo-123!']);
        $hash = $user->password;

        $this->withHeaders($this->confirmedHeadersFor($user))->patchJson('/api/v1/account/password', ['password' => 'Regi-Jelszo-123!'])->assertOk();

        $this->assertSame($hash, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    // ---------- közösségi fiókok ----------

    public function test_the_linked_social_accounts_are_listed_without_provider_ids(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-secret-id']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-secret-id', 'refresh_token' => 'apple-refresh']);
        SocialAccount::create(['user_id' => User::factory()->create()->id, 'provider' => 'facebook', 'provider_user_id' => 'idegen']);

        $response = $this->getJson('/api/v1/account/social', $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.provider', 'google')
            ->assertJsonPath('data.1.provider', 'apple');

        $this->assertStringNotContainsString('secret-id', $response->getContent());
        $this->assertStringNotContainsString('apple-refresh', $response->getContent());
    }

    public function test_a_social_account_is_unlinked_after_a_confirmation(): void
    {
        $user = User::factory()->create();
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->deleteJson("/api/v1/account/social/{$google->id}", [], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
        $this->assertModelExists($google);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson("/api/v1/account/social/{$google->id}")->assertNoContent();

        $this->assertModelMissing($google);
    }

    public function test_the_last_sign_in_method_cannot_be_unlinked(): void
    {
        $user = User::factory()->create(['password' => null, 'email_verified_at' => null]);
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson("/api/v1/account/social/{$google->id}")
            ->assertStatus(409)->assertJsonPath('error', 'last_sign_in_method');

        $this->assertModelExists($google);
    }

    public function test_another_users_social_account_cannot_be_unlinked(): void
    {
        $user = User::factory()->create();
        $foreign = SocialAccount::create(['user_id' => User::factory()->create()->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson("/api/v1/account/social/{$foreign->id}")->assertNotFound();

        $this->assertModelExists($foreign);
    }

    public function test_unlinking_an_apple_account_revokes_its_token_and_a_failure_keeps_the_link(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $apple = SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub', 'refresh_token' => 'apple-refresh-1', 'refresh_token_client_id' => 'hu.booker.app']);
        $mock = $this->mock(AppleAuthService::class);
        $mock->shouldReceive('revokeRefreshToken')->once()->with('apple-refresh-1', 'hu.booker.app')->andThrow(new AppleTokenRevocationException('Apple nem elérhető'));

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson("/api/v1/account/social/{$apple->id}")
            ->assertStatus(502)->assertJsonPath('error', 'apple_revocation_failed');
        $this->assertModelExists($apple);
        Exceptions::assertReported(AppleTokenRevocationException::class);

        $mock->shouldReceive('revokeRefreshToken')->once()->with('apple-refresh-1', 'hu.booker.app');

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson("/api/v1/account/social/{$apple->id}")->assertNoContent();
        $this->assertModelMissing($apple);
    }
}
