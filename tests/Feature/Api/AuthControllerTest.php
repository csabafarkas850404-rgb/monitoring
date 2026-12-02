<?php

namespace Tests\Feature\Api;

use App\Models\RefreshToken;
use App\Models\User;
use App\Services\JwtService;
use App\Services\RefreshTokenService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Az API autentikáció HTTP-szerződése (App\Http\Controllers\Api\
 * AuthController). A rotáció részletes szabályai (grace period, lopás-
 * észlelés) a RefreshTokenServiceTest-ben, a middleware ágai a
 * JwtAuthMiddlewareTest-ben vannak.
 */
class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'password';

    public function test_login_returns_a_token_pair_that_authenticates_the_user(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 300)
            ->assertJsonPath('refresh_token_expires_in', 30 * 86400);
        $this->assertDatabaseHas('refresh_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $response->json('refresh_token')),
        ]);
        $this->withToken($response->json('access_token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    /**
     * Ha a jelszó-ellenőrzés és a token beírása között egy fiókátvétel
     * törölte a jelszót, a most kiadott refresh token nem élheti túl.
     */
    public function test_login_revokes_the_new_token_when_the_password_was_removed_meanwhile(): void
    {
        $user = User::factory()->create();
        RefreshToken::created(fn () => DB::table('users')->where('id', $user->id)->update(['password' => null]));

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('auth.failed')]);

        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_login_dispatches_the_login_event_on_the_jwt_guard(): void
    {
        $user = User::factory()->create();
        Event::fake([Login::class]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        Event::assertDispatched(Login::class, fn (Login $event): bool => $event->guard === 'jwt' && $event->user->is($user));
    }

    public function test_login_returns_422_and_dispatches_the_failed_event_for_a_wrong_password(): void
    {
        $user = User::factory()->create();
        Event::fake([Failed::class]);

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')]);
        $this->assertDatabaseCount('refresh_tokens', 0);
        Event::assertDispatched(Failed::class, fn (Failed $event): bool => $event->guard === 'jwt'
            && $event->user?->is($user)
            && ! array_key_exists('password', $event->credentials));
    }

    public function test_login_returns_422_for_an_unknown_email(): void
    {
        $response = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => self::PASSWORD]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')]);
    }

    public function test_login_returns_422_when_the_credentials_are_missing(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_returns_429_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertTooManyRequests()
            ->assertJsonPath('error', 'too_many_requests')
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'Próbáld újra'))
            ->assertHeader('Retry-After');
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    /**
     * Elosztott jelszópróbálgatás: az email+IP zár IP-nként külön számol, ezért a címenkénti,
     * IP-független zár (20 hibás próba / 15 perc) a sok IP-ről jövő támadást fogja meg.
     */
    public function test_login_is_locked_per_email_after_many_failures_from_different_ips(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$attempt}"])
                ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.200'])
            ->postJson('/api/v1/auth/login', ['email' => strtoupper($user->email), 'password' => self::PASSWORD])
            ->assertTooManyRequests()
            ->assertJsonPath('error', 'too_many_requests')
            ->assertHeader('Retry-After');
        $this->assertDatabaseCount('refresh_tokens', 0);

        $this->travel(16)->minutes();

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.200'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();
    }

    public function test_the_email_wide_lock_does_not_affect_other_addresses(): void
    {
        $locked = User::factory()->create();
        $other = User::factory()->create();

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.2.0.{$attempt}"])
                ->postJson('/api/v1/auth/login', ['email' => $locked->email, 'password' => 'wrong-password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.200'])
            ->postJson('/api/v1/auth/login', ['email' => $other->email, 'password' => self::PASSWORD])
            ->assertOk();
    }

    public function test_login_returns_403_for_a_suspended_account(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.account_suspended'), 'error' => 'account_suspended']);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_login_returns_403_for_an_admin_who_needs_two_step_verification(): void
    {
        config(['mfa.enabled' => true]);
        $admin = User::factory()->admin()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertForbidden()
            ->assertJsonPath('error', 'mfa_required');
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_refresh_returns_a_new_pair_and_replaces_the_used_refresh_token(): void
    {
        $user = User::factory()->create();
        $issued = app(RefreshTokenService::class)->issue($user);

        $response = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $issued->plainTextToken]);

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNotSame($issued->plainTextToken, $response->json('refresh_token'));
        $this->assertDatabaseCount('refresh_tokens', 1);
        $this->assertDatabaseHas('refresh_tokens', [
            'family_id' => $issued->familyId,
            'token_hash' => hash('sha256', $response->json('refresh_token')),
            'previous_token_hash' => hash('sha256', $issued->plainTextToken),
        ]);
        $this->withToken($response->json('access_token'))->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_refresh_returns_401_for_an_unknown_refresh_token(): void
    {
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => str_repeat('a', 64)])
            ->assertUnauthorized()
            ->assertExactJson(['message' => __('api-auth.refresh_token_invalid'), 'error' => 'invalid_grant']);
    }

    public function test_refresh_returns_422_without_a_refresh_token(): void
    {
        $this->postJson('/api/v1/auth/refresh', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('refresh_token');
    }

    public function test_refresh_returns_403_for_a_suspended_user_and_keeps_the_refresh_token_usable(): void
    {
        $user = User::factory()->create();
        $issued = app(RefreshTokenService::class)->issue($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $issued->plainTextToken])
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');

        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $issued->plainTextToken)]);
        $this->assertDatabaseCount('refresh_tokens', 1);
    }

    public function test_refresh_returns_401_for_a_deleted_account(): void
    {
        $user = User::factory()->create();
        $issued = app(RefreshTokenService::class)->issue($user);
        $user->delete();

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $issued->plainTextToken])->assertUnauthorized();

        $this->assertDatabaseMissing('refresh_tokens', ['family_id' => $issued->familyId]);
    }

    public function test_logout_revokes_this_session_and_the_access_token(): void
    {
        $user = User::factory()->create();
        [$accessToken, $refreshToken] = $this->loginAs($user);
        $otherSession = app(RefreshTokenService::class)->issue($user);
        Event::fake([Logout::class]);

        $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->withToken($accessToken)->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_revoked');
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refreshToken])->assertUnauthorized();
        $this->assertDatabaseHas('refresh_tokens', ['family_id' => $otherSession->familyId]);
        Event::assertDispatched(Logout::class, fn (Logout $event): bool => $event->guard === 'jwt' && $event->user->is($user));
    }

    public function test_logout_from_all_devices_revokes_every_session(): void
    {
        $user = User::factory()->create();
        [$accessToken] = $this->loginAs($user);
        $otherSession = app(RefreshTokenService::class)->issue($user);

        $this->withToken($accessToken)->postJson('/api/v1/auth/logout', ['all_devices' => true])->assertNoContent();

        $this->assertDatabaseMissing('refresh_tokens', ['user_id' => $user->id]);
    }

    public function test_logout_does_not_revoke_another_users_session_with_the_same_session_id(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();
        $victimSession = app(RefreshTokenService::class)->issue($victim);
        $forgedSessionToken = app(JwtService::class)->generate($user, $victimSession->familyId)->token;

        $this->withToken($forgedSessionToken)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertDatabaseHas('refresh_tokens', ['family_id' => $victimSession->familyId]);
    }

    public function test_me_returns_the_user_from_the_token_without_database_queries(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        [$accessToken] = $this->loginAs($user);
        $this->expectsDatabaseQueryCount(0);

        $this->withToken($accessToken)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => 'hu',
                'email_verified_at' => $user->email_verified_at->toIso8601String(),
            ]]);
    }

    public function test_me_returns_401_without_an_access_token(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertJsonPath('error', 'token_missing');
    }

    /**
     * @return array{0: string, 1: string} access token, refresh token
     */
    private function loginAs(User $user): array
    {
        $refreshToken = app(RefreshTokenService::class)->issue($user);

        return [app(JwtService::class)->generate($user, $refreshToken->familyId)->token, $refreshToken->plainTextToken];
    }
}
