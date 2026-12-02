<?php

namespace Tests\Feature\Api;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesOidcProviders;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * POST /api/v1/account/social/{provider}: a webes account.social.connect
 * megfelelője natív tokennel, közös SocialAccountLinkService mögött.
 */
class AccountSocialLinkControllerTest extends TestCase
{
    use FakesOidcProviders, IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-google-web-client',
            'services.google.mobile_client_ids' => ['test-google-ios-client'],
        ]);
    }

    private function link(User $user, string $provider = 'google', array $payload = [], bool $confirmed = true)
    {
        $headers = $confirmed ? $this->confirmedHeadersFor($user) : ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];

        return $this->withHeaders($headers)->postJson("/api/v1/account/social/{$provider}", $payload);
    }

    public function test_it_requires_a_token_and_a_fresh_confirmation(): void
    {
        $this->postJson('/api/v1/account/social/google', [])->assertUnauthorized();

        $this->link(User::factory()->create(), 'google', [], confirmed: false)
            ->assertForbidden()->assertJsonPath('error', 'confirmation_required');
    }

    public function test_a_google_account_is_linked_and_the_updated_list_returned(): void
    {
        $this->fakeOidcJwks();
        $user = User::factory()->create();

        $this->link($user, 'google', ['id_token' => $this->googleIdToken(['sub' => 'g-77', 'email' => 'other@example.com'])])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.provider', 'google');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-77']);
    }

    public function test_linking_the_same_account_again_is_idempotent(): void
    {
        $this->fakeOidcJwks();
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-77']);

        $this->link($user, 'google', ['id_token' => $this->googleIdToken(['sub' => 'g-77'])])
            ->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame(1, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_an_account_linked_to_another_user_is_a_conflict(): void
    {
        $this->fakeOidcJwks();
        $owner = User::factory()->create();
        SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'g-77']);
        $user = User::factory()->create();

        $this->link($user, 'google', ['id_token' => $this->googleIdToken(['sub' => 'g-77'])])
            ->assertStatus(409)->assertJsonPath('error', 'social_account_taken');

        $this->assertSame(0, SocialAccount::where('user_id', $user->id)->count());
    }

    public function test_a_second_account_of_the_same_provider_is_a_conflict(): void
    {
        $this->fakeOidcJwks();
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);

        $this->link($user, 'google', ['id_token' => $this->googleIdToken(['sub' => 'g-2'])])
            ->assertStatus(409)->assertJsonPath('error', 'social_provider_already_linked');
    }

    public function test_an_invalid_provider_token_is_rejected_and_links_nothing(): void
    {
        $this->fakeOidcJwks();
        $user = User::factory()->create();

        $this->link($user, 'google', ['id_token' => $this->googleIdToken(['aud' => 'someone-else'])])
            ->assertJsonPath('error', 'invalid_social_token');
        $this->link($user, 'google', [])->assertUnprocessable();

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_a_disabled_or_unknown_provider_is_a_404(): void
    {
        $user = User::factory()->create();
        config(['login.methods.google' => false]);

        $this->link($user, 'google', ['id_token' => 'x'])->assertNotFound();
        $this->link($user, 'myspace', ['id_token' => 'x'])->assertNotFound();
    }

    public function test_the_apple_refresh_token_is_stored_with_the_link(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $applePrivateKey);
        config([
            'services.apple.client_id' => 'hu.booker.web',
            'services.apple.bundle_ids' => ['hu.booker.app'],
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $applePrivateKey,
        ]);
        $this->fakeOidcJwks(['https://appleid.apple.com/auth/token' => Http::response([
            'id_token' => $this->appleIdToken(['sub' => 'apple-9']), 'refresh_token' => 'apple-refresh-9', 'access_token' => 'a',
        ])]);
        $user = User::factory()->create();

        $this->link($user, 'apple', [
            'identity_token' => $this->appleIdToken(['sub' => 'apple-9']),
            'nonce' => 'raw-nonce-123',
            'authorization_code' => 'code-1',
        ])->assertOk()->assertJsonPath('data.0.provider', 'apple');

        $this->assertSame('apple-refresh-9', SocialAccount::where('provider_user_id', 'apple-9')->first()->refresh_token);
    }

    public function test_the_link_is_audited_with_the_api_user_as_actor_and_a_redacted_refresh_token(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $applePrivateKey);
        config([
            'services.apple.client_id' => 'hu.booker.web',
            'services.apple.bundle_ids' => ['hu.booker.app'],
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $applePrivateKey,
        ]);
        $this->fakeOidcJwks(['https://appleid.apple.com/auth/token' => Http::response([
            'id_token' => $this->appleIdToken(['sub' => 'apple-10']), 'refresh_token' => 'apple-refresh-10', 'access_token' => 'a',
        ])]);
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->link($user, 'apple', [
            'identity_token' => $this->appleIdToken(['sub' => 'apple-10']),
            'nonce' => 'raw-nonce-123',
            'authorization_code' => 'code-1',
        ])->assertOk();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->auditableType === SocialAccount::class
            && $job->event === 'created'
            && $job->userId === $user->id
            && $job->context['source'] === 'api:api.v1.account.social.store'
            && $job->newValues['provider_user_id'] === 'apple-10'
            && ! str_contains((string) json_encode($job->newValues), 'apple-refresh-10'));
    }
}
