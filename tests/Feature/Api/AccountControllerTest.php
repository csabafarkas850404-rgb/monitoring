<?php

namespace Tests\Feature\Api;

use App\Exceptions\AppleTokenRevocationException;
use App\Models\DynamoFcmToken;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Stripe\Exception\ApiConnectionException;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * DELETE /api/v1/account (App\Http\Controllers\Api\AccountController): a
 * webessel azonos AccountDeletionService, megerősítéssel, a refresh tokenek és
 * a push-tokenek törlésével és az Apple-token visszavonásával.
 */
class AccountControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private const string APPLE_REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    /** @var list<string> */
    private array $createdPushTokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        $ecKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($ecKey, $applePrivateKey);

        config([
            'services.apple.client_id' => 'hu.booker.web',
            'services.apple.bundle_ids' => ['hu.booker.app'],
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $applePrivateKey,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPushTokens as $token) {
            DynamoFcmToken::find($token)?->delete();
        }

        parent::tearDown();
    }

    private function pushToken(User $user, string $platform): string
    {
        $token = $this->createdPushTokens[] = 'token-'.Str::uuid();
        DynamoFcmToken::register($user->id, $token, $platform);

        return $token;
    }

    /**
     * @return array<string, string>
     */
    private function body(): array
    {
        return ['acknowledge_deletion' => true];
    }

    public function test_it_deletes_the_account_revokes_the_refresh_tokens_and_drops_the_push_tokens(): void
    {
        Http::fake();
        $user = User::factory()->create(['email' => 'torlendo@example.com']);
        app(RefreshTokenService::class)->issue($user);
        $ios = $this->pushToken($user, 'ios');
        $android = $this->pushToken($user, 'android');
        $otherUser = User::factory()->create();
        $othersToken = $this->pushToken($otherUser, 'ios');

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        $user->refresh();
        $this->assertNotNull($user->deleted_at);
        $this->assertSame('deleted-'.$user->id.'@deleted.local', $user->email);
        $this->assertSame(0, RefreshToken::where('user_id', $user->id)->count());
        $this->assertNull(DynamoFcmToken::find($ios));
        $this->assertNull(DynamoFcmToken::find($android));
        $this->assertNotNull(DynamoFcmToken::find($othersToken));
    }

    public function test_the_refresh_token_of_the_deleted_account_no_longer_works(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $issued = app(RefreshTokenService::class)->issue($user);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $issued->plainTextToken])
            ->assertUnauthorized()->assertJsonPath('error', 'invalid_grant');
    }

    public function test_the_access_token_used_for_the_deletion_is_blacklisted(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);

        $this->withHeaders($headers)->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        $this->withToken(substr($headers['Authorization'], 7))->getJson('/api/v1/auth/me')
            ->assertUnauthorized()->assertJsonPath('error', 'token_revoked');
    }

    public function test_it_needs_a_confirmation_and_an_acknowledgement(): void
    {
        $user = User::factory()->create();
        $accessToken = $this->accessTokenFor($user)['token'];

        $this->withToken($accessToken)->deleteJson('/api/v1/account', $this->body())
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['acknowledge_deletion']);
        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', ['acknowledge_deletion' => false])
            ->assertUnprocessable();

        $this->assertNull($user->fresh()->deleted_at);
    }

    public function test_it_needs_authentication(): void
    {
        $this->deleteJson('/api/v1/account', $this->body())->assertUnauthorized();
    }

    /**
     * A web account.* útvonalaival azonosan a hiányos profil és az
     * aktiválatlan e-mail nem akadály: a user ezekkel is törölhesse a fiókját.
     */
    public function test_a_user_with_an_incomplete_profile_can_delete_the_account(): void
    {
        Http::fake();
        $user = User::factory()->withoutProfile()->unverified()->create();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        $this->assertNotNull($user->fresh()->deleted_at);
    }

    public function test_a_suspended_account_cannot_delete_itself_as_on_the_web(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())
            ->assertForbidden()->assertJsonPath('error', 'account_suspended');

        $this->assertNull($user->fresh()->deleted_at);
    }

    // ---------- Apple ----------

    private function appleUser(): User
    {
        $user = User::factory()->withoutPassword()->create();
        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'apple',
            'provider_user_id' => 'apple-sub-1',
            'refresh_token' => 'apple-refresh-1',
            'refresh_token_client_id' => 'hu.booker.app',
        ]);

        return $user;
    }

    public function test_it_revokes_the_apple_refresh_token_before_deleting(): void
    {
        Http::fake([self::APPLE_REVOKE_URL => Http::response('')]);
        $user = $this->appleUser();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::APPLE_REVOKE_URL
            && $request['token'] === 'apple-refresh-1'
            && $request['client_id'] === 'hu.booker.app');
        $this->assertNotNull($user->fresh()->deleted_at);
        $this->assertSame(0, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_an_apple_token_the_apple_already_considers_invalid_does_not_block_the_deletion(): void
    {
        Http::fake([self::APPLE_REVOKE_URL => Http::response(['error' => 'invalid_grant'], 400)]);
        $user = $this->appleUser();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())->assertNoContent();

        $this->assertNotNull($user->fresh()->deleted_at);
    }

    public function test_a_failed_apple_revocation_aborts_the_deletion_and_keeps_the_account(): void
    {
        Exceptions::fake();
        Http::fake([self::APPLE_REVOKE_URL => Http::response('', 503)]);
        $user = $this->appleUser();
        app(RefreshTokenService::class)->issue($user);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())
            ->assertStatus(502)->assertJsonPath('error', 'apple_revocation_failed');

        $this->assertNull($user->fresh()->deleted_at);
        $this->assertSame(1, SocialAccount::where('user_id', $user->id)->count());
        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->count());
        Exceptions::assertReported(AppleTokenRevocationException::class);
    }

    // ---------- hibák ----------

    public function test_a_failed_subscription_cancellation_aborts_the_deletion(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $this->mock(AccountDeletionService::class)->shouldReceive('deleteAccount')->once()->andThrow(new ApiConnectionException('Stripe nem elérhető'));

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())
            ->assertStatus(502)->assertJsonPath('error', 'subscription_cancellation_failed');

        Exceptions::assertReported(ApiConnectionException::class);
    }

    public function test_an_unexpected_failure_is_reported_and_answered_with_a_coded_error(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $this->mock(AccountDeletionService::class)->shouldReceive('deleteAccount')->once()->andThrow(new RuntimeException('váratlan'));

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account', $this->body())
            ->assertStatus(500)->assertJsonPath('error', 'account_deletion_failed');

        Exceptions::assertReported(RuntimeException::class);
    }
}
