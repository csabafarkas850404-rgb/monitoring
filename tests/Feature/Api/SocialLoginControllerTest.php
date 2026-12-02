<?php

namespace Tests\Feature\Api;

use App\Enums\AbuseSignalKind;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\Profile;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Notifications\VerifyEmailQueued;
use App\Services\AbuseBlocklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Concerns\FakesOidcProviders;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * POST /api/v1/auth/social/{provider} és /social/complete (App\Http\Controllers\
 * Api\SocialLoginController): natív SDK-tokenes Google-, Facebook- és Apple-
 * belépés. A döntési szabályok a webes SocialLoginController-ével azonosak.
 */
class SocialLoginControllerTest extends TestCase
{
    use FakesOidcProviders, RefreshDatabase, SeedsLegalCompliance;

    private const string APPLE_TOKEN_URL = 'https://appleid.apple.com/auth/token';

    protected function setUp(): void
    {
        parent::setUp();

        $ecKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($ecKey, $applePrivateKey);

        config([
            'services.google.client_id' => 'test-google-web-client',
            'services.google.mobile_client_ids' => ['test-google-ios-client'],
            'services.facebook.client_id' => 'test-facebook-app',
            'services.facebook.client_secret' => 'test-facebook-secret',
            'services.apple.client_id' => 'hu.booker.web',
            'services.apple.bundle_ids' => ['hu.booker.app'],
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $applePrivateKey,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function completePayload(string $registrationToken, array $overrides = []): array
    {
        return array_merge([
            'registration_token' => $registrationToken,
            'name' => 'Teszt Elek',
            'birthdate' => '1990-05-17',
            'gender' => 'male',
            'country_code' => 'HU',
            'terms' => 1,
        ], $overrides);
    }

    private function fakeAppleTokenExchange(string $sub = 'apple-sub-1', string $refreshToken = 'apple-refresh-1', int $status = 200): void
    {
        $this->fakeOidcJwks([
            self::APPLE_TOKEN_URL => Http::response(
                $status === 200
                    ? ['id_token' => $this->appleIdToken(['sub' => $sub]), 'refresh_token' => $refreshToken, 'access_token' => 'apple-access']
                    : ['error' => 'invalid_grant'],
                $status,
            ),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function applePayload(array $overrides = []): array
    {
        return array_merge([
            'identity_token' => $this->appleIdToken(),
            'nonce' => 'raw-nonce-123',
            'authorization_code' => 'apple-code-1',
        ], $overrides);
    }

    private function fakeFacebook(string $id = 'fb-1', ?string $email = 'fb.user@example.com', string $debugAppId = 'test-facebook-app', bool $valid = true): void
    {
        Http::fake([
            'https://graph.facebook.com/debug_token*' => Http::response(['data' => ['is_valid' => $valid, 'app_id' => $debugAppId, 'type' => 'USER']]),
        ]);

        $driver = Mockery::mock();
        $driver->shouldReceive('fields')->andReturnSelf();
        $driver->shouldReceive('userFromToken')->with('fb-access-token')->andReturn(SocialiteUser::fake(['id' => $id, 'email' => $email]));
        Socialite::shouldReceive('driver')->with('facebook')->andReturn($driver);
    }

    // ---------- Google ----------

    public function test_google_login_of_a_new_user_returns_a_registration_token_and_creates_nothing(): void
    {
        $this->fakeOidcJwks();

        $response = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()]);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('status', 'registration_incomplete')
            ->assertJsonPath('email', 'google.user@example.com')
            ->assertJsonPath('email_required', false)
            ->assertJsonPath('name', null)
            ->assertJsonPath('registration_token_expires_in', 900);
        $this->assertSame(64, strlen($response->json('registration_token')));
        $this->assertArrayNotHasKey('access_token', $response->json());
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_the_registration_can_be_completed_and_logs_the_user_in(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');

        $response = $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token));

        $response->assertCreated()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('removed_sign_in_methods', []);
        $user = User::where('email', 'google.user@example.com')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertSame('Teszt Elek', $user->name);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-sub-1']);
        $this->assertSame('male', Profile::where('user_id', $user->id)->firstOrFail()->gender->value);
        $this->assertDatabaseHas('legal_acceptances', ['user_id' => $user->id, 'type' => 'terms', 'region_code' => 'EU']);
        $this->withToken($response->json('access_token'))->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_a_registration_token_is_single_use(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');
        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))->assertCreated();

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))
            ->assertStatus(410)
            ->assertJsonPath('error', 'registration_expired');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_unknown_registration_token_is_rejected_as_expired(): void
    {
        $this->seedLegalCompliance();

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload(str_repeat('a', 64)))
            ->assertStatus(410)
            ->assertJsonPath('error', 'registration_expired');
    }

    public function test_a_tampered_registration_token_entry_is_rejected_as_expired(): void
    {
        $this->seedLegalCompliance();
        $token = str_repeat('b', 64);
        Cache::put('social_registration:'.hash('sha256', $token), 'not-an-encrypted-payload', now()->addMinutes(5));

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))->assertStatus(410);
    }

    public function test_the_registration_token_expires(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');

        $this->travel(16)->minutes();

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))->assertStatus(410);
    }

    public function test_completion_validates_the_web_registration_fields(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');

        $this->postJson('/api/v1/auth/social/complete', ['registration_token' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'birthdate', 'gender', 'country_code']);
        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token, ['birthdate' => now()->subYears(10)->toDateString()]))
            ->assertJsonValidationErrors('birthdate');
        $payload = $this->completePayload($token);
        unset($payload['terms']);
        $this->postJson('/api/v1/auth/social/complete', $payload)->assertJsonValidationErrors('terms');
        $this->assertDatabaseCount('users', 0);

        // A hibás beküldés nem emésztette fel a tokent.
        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))->assertCreated();
    }

    public function test_completion_rejects_an_email_registered_since_the_login(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');
        User::factory()->create(['email' => 'google.user@example.com']);

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('auth.social.email_exists')]);
    }

    public function test_an_unverified_provider_email_leads_to_an_activation_instead_of_a_token(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken(['email_verified' => false])])->json('registration_token');

        $response = $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token));

        $response->assertCreated()->assertJsonPath('status', 'verification_required')->assertJsonStructure(['activation_token']);
        $this->assertArrayNotHasKey('access_token', $response->json());
        $user = User::where('email', 'google.user@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailQueued::class);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_a_known_social_account_logs_in_without_a_new_user(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-sub-1']);
        $this->fakeOidcJwks();

        $response = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()]);

        $response->assertOk()->assertJsonPath('status', 'authenticated');
        $this->withToken($response->json('access_token'))->getJson('/api/v1/auth/me')->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_verified_provider_email_links_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'google.user@example.com']);
        $this->fakeOidcJwks();

        $response = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()]);

        $response->assertOk()->assertJsonPath('status', 'authenticated')->assertJsonPath('removed_sign_in_methods', []);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);
        $this->assertNotNull($user->fresh()->password);
    }

    /**
     * Aktiválatlan fióknál átvétel: a regisztráló belépési módjai törlődnek (mint a weben).
     */
    public function test_linking_to_an_unverified_account_claims_it(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'google.user@example.com']);
        $this->fakeOidcJwks();

        $response = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()]);

        $response->assertOk()->assertJsonPath('status', 'authenticated')->assertJsonPath('removed_sign_in_methods', ['password']);
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);
    }

    public function test_an_unverified_provider_email_never_links_to_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'google.user@example.com']);
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken(['email_verified' => false])])
            ->assertStatus(409)
            ->assertJsonPath('error', 'social_email_taken');
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_a_suspended_user_gets_no_token_and_is_not_claimed(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'google.user@example.com']);
        $user->forceFill(['suspended_at' => now()])->save();
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');
        $this->assertNotNull($user->fresh()->password);
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_a_known_social_account_of_an_unverified_user_cannot_log_in(): void
    {
        $user = User::factory()->unverified()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-sub-1']);
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])
            ->assertForbidden()
            ->assertJsonPath('error', 'email_not_verified');
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_a_blocklisted_email_cannot_register_through_a_social_account(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'google.user@example.com');
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])
            ->assertForbidden()
            ->assertJsonPath('error', 'email_not_allowed');
    }

    public function test_a_failed_registration_leaves_no_half_created_account(): void
    {
        $this->seedLegalCompliance();
        $this->fakeOidcJwks();
        $token = $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->json('registration_token');
        // Egy párhuzamos kérés már összekötötte ezt a provider-fiókot: a kötés elhasal, a user nem maradhat.
        $other = User::factory()->create();
        SocialAccount::create(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => 'google-sub-1']);

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))
            ->assertStatus(409)
            ->assertJsonPath('error', 'social_email_taken');
        $this->assertDatabaseMissing('users', ['email' => 'google.user@example.com']);
    }

    // ---------- Google: tokenellenőrzés ----------

    public function test_a_rejected_provider_token_is_audited_as_a_failed_social_login(): void
    {
        $this->fakeOidcJwks();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken(['aud' => 'someone-elses-client'])])
            ->assertUnauthorized();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'social_login_failed'
            && $job->auditableId === 'social:google'
            && $job->userId === null
            && $job->context['source'] === 'api:api.v1.auth.social.login');
    }

    public function test_a_google_token_with_a_wrong_audience_issuer_or_expiry_is_rejected(): void
    {
        $this->fakeOidcJwks();

        foreach ([['aud' => 'someone-elses-client'], ['iss' => 'https://evil.example.com'], ['exp' => now()->subHour()->getTimestamp()]] as $override) {
            $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken($override)])
                ->assertUnauthorized()
                ->assertJsonPath('error', 'invalid_social_token');
        }
    }

    public function test_a_google_token_signed_with_another_key_is_rejected(): void
    {
        $this->fakeOidcJwks();
        $foreign = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($foreign, $foreignPem);
        $token = $this->signOidcToken([
            'iss' => 'https://accounts.google.com', 'aud' => 'test-google-ios-client', 'sub' => 'x', 'email' => 'x@example.com',
            'exp' => now()->addHour()->getTimestamp(),
        ], privateKey: $foreignPem);

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $token])->assertUnauthorized();
    }

    public function test_an_unsigned_or_garbage_token_is_rejected(): void
    {
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => 'not-a-jwt'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken(['sub' => ''])])->assertUnauthorized();
    }

    public function test_the_jwks_is_cached_and_refetched_only_for_an_unknown_key_id(): void
    {
        $this->fakeOidcJwks();

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])->assertOk();
        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken(['sub' => 'other'])])->assertOk();
        $this->assertCount(1, Http::recorded(fn (HttpRequest $request): bool => $request->url() === self::GOOGLE_JWKS_URL));

        $unknownKid = $this->signOidcToken([
            'iss' => 'https://accounts.google.com', 'aud' => 'test-google-ios-client', 'sub' => 'x', 'exp' => now()->addHour()->getTimestamp(),
        ], kid: 'rotated-key');
        $this->postJson('/api/v1/auth/social/google', ['id_token' => $unknownKid])->assertUnauthorized();
        $this->assertCount(2, Http::recorded(fn (HttpRequest $request): bool => $request->url() === self::GOOGLE_JWKS_URL));
    }

    public function test_an_unreachable_jwks_gives_a_503_instead_of_a_wrong_verdict(): void
    {
        Http::fake([self::GOOGLE_JWKS_URL => Http::response('', 500)]);

        $this->postJson('/api/v1/auth/social/google', ['id_token' => $this->googleIdToken()])
            ->assertStatus(503)
            ->assertJsonPath('error', 'social_provider_unavailable');
    }

    // ---------- Facebook ----------

    public function test_facebook_login_of_a_new_user_completes_like_google(): void
    {
        $this->seedLegalCompliance();
        $this->fakeFacebook();

        $response = $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token']);

        $response->assertOk()->assertJsonPath('status', 'registration_incomplete')->assertJsonPath('email', 'fb.user@example.com');
        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($response->json('registration_token')))
            ->assertCreated()
            ->assertJsonPath('status', 'authenticated');
        $this->assertDatabaseHas('social_accounts', ['provider' => 'facebook', 'provider_user_id' => 'fb-1']);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'debug_token')
            && $request['access_token'] === 'test-facebook-app|test-facebook-secret'
            && $request['input_token'] === 'fb-access-token');
    }

    public function test_a_facebook_token_of_another_app_or_an_invalid_one_is_rejected(): void
    {
        $this->fakeFacebook(debugAppId: 'some-other-app');
        $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'invalid_social_token');

        $this->fakeFacebook(valid: false);
        $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])->assertUnauthorized();
    }

    /**
     * A web a Facebooknál a címtulajdonos belépő linkes megerősítését kéri, ami egy
     * böngésző-sessionhöz kötött - az API-n nincs ilyen, ezért nem köt automatikusan.
     */
    public function test_facebook_never_links_to_an_existing_account_automatically_but_asks_the_owner_by_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'fb.user@example.com']);
        $this->fakeFacebook();

        $response = $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token']);

        $response->assertOk()
            ->assertJsonPath('status', 'email_confirmation_required')
            ->assertJsonStructure(['message', 'challenge_id'])
            ->assertJsonMissingPath('access_token');
        $this->assertDatabaseCount('social_accounts', 0);
        Notification::assertSentTo($user, LoginLinkNotification::class);
    }

    public function test_the_login_link_consumed_with_the_challenge_id_signs_in_and_links_the_facebook_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'fb.user@example.com']);
        $this->fakeFacebook();
        $challengeId = $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])->json('challenge_id');
        $token = $this->loginLinkToken($user);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $token, 'challenge_id' => $challengeId])
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('linked_provider', 'facebook');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'fb-1']);
    }

    /**
     * Másik eszközön megnyitott link: beléptet, de a Facebook-fiókot nem köti össze.
     */
    public function test_the_login_link_consumed_without_the_challenge_id_does_not_link_the_facebook_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'fb.user@example.com']);
        $this->fakeFacebook();
        $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token']);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $this->loginLinkToken($user)])
            ->assertOk()->assertJsonPath('linked_provider', null);

        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_another_challenge_id_or_user_does_not_link_the_facebook_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'fb.user@example.com']);
        $this->fakeFacebook();
        $challengeId = $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])->json('challenge_id');
        $other = User::factory()->create();
        $this->postJson('/api/v1/auth/link/send', ['email' => $other->email])->assertOk();
        $otherToken = $this->loginLinkToken($other);

        // A challenge másik user belépő linkjével nem használható fel.
        $this->postJson('/api/v1/auth/link/consume', ['token' => $otherToken, 'challenge_id' => $challengeId])->assertOk()->assertJsonPath('linked_provider', null);
        $this->assertDatabaseCount('social_accounts', 0);

        // A megerősítés a challenge-dzsel is csak egyszer kötött volna (a pull elhasználta): az eredeti link már nem köt.
        $this->postJson('/api/v1/auth/link/consume', ['token' => $this->loginLinkToken($user), 'challenge_id' => $challengeId])->assertOk()->assertJsonPath('linked_provider', null);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_facebook_with_an_existing_email_is_a_conflict_when_the_login_link_is_disabled(): void
    {
        config(['login.methods.email_link' => false]);
        User::factory()->create(['email' => 'fb.user@example.com']);
        $this->fakeFacebook();

        $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])
            ->assertStatus(409)
            ->assertJsonPath('error', 'social_email_taken');
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_facebook_does_not_send_a_link_to_a_suspended_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'fb.user@example.com']);
        $user->forceFill(['suspended_at' => now()])->save();
        $this->fakeFacebook();

        $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token'])
            ->assertForbidden()->assertJsonPath('error', 'account_suspended');
        Notification::assertNothingSent();
    }

    private function loginLinkToken(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) use (&$token): bool {
            $token = Str::afterLast($notification->url, '/');

            return true;
        });

        return $token;
    }

    public function test_a_facebook_account_without_an_email_asks_for_one_and_stays_unverified(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->fakeFacebook(email: null);

        $response = $this->postJson('/api/v1/auth/social/facebook', ['access_token' => 'fb-access-token']);
        $response->assertOk()->assertJsonPath('email', null)->assertJsonPath('email_required', true);
        $token = $response->json('registration_token');

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($token, ['email' => 'typed@example.com']))
            ->assertCreated()
            ->assertJsonPath('status', 'verification_required');
        $this->assertFalse(User::where('email', 'typed@example.com')->firstOrFail()->hasVerifiedEmail());
    }

    // ---------- Apple ----------

    public function test_apple_login_of_a_new_user_stores_the_encrypted_refresh_token_on_completion(): void
    {
        $this->seedLegalCompliance();
        $this->fakeAppleTokenExchange();

        $response = $this->postJson('/api/v1/auth/social/apple', $this->applePayload(['name' => 'Apple Felhasználó']));

        $response->assertOk()
            ->assertJsonPath('status', 'registration_incomplete')
            ->assertJsonPath('email', 'apple.user@example.com')
            ->assertJsonPath('name', 'Apple Felhasználó');
        $this->postJson('/api/v1/auth/social/complete', $this->completePayload($response->json('registration_token')))
            ->assertCreated()
            ->assertJsonPath('status', 'authenticated');

        $account = SocialAccount::where('provider', 'apple')->firstOrFail();
        $this->assertSame('apple-sub-1', $account->provider_user_id);
        $this->assertSame('apple-refresh-1', $account->refresh_token);
        $this->assertSame('hu.booker.app', $account->refresh_token_client_id);
        $this->assertNotSame('apple-refresh-1', DB::table('social_accounts')->where('id', $account->id)->value('refresh_token'));
        $this->assertArrayNotHasKey('refresh_token', $account->toArray());
    }

    public function test_the_apple_code_is_exchanged_with_a_signed_client_secret(): void
    {
        $this->fakeAppleTokenExchange();

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload())->assertOk();

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::APPLE_TOKEN_URL
            && $request['grant_type'] === 'authorization_code'
            && $request['code'] === 'apple-code-1'
            && $request['client_id'] === 'hu.booker.app'
            && substr_count((string) $request['client_secret'], '.') === 2);
    }

    public function test_a_known_apple_account_logs_in_and_keeps_the_latest_refresh_token(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub-1', 'refresh_token' => 'old-refresh']);
        $this->fakeAppleTokenExchange(refreshToken: 'new-refresh');

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload())->assertOk()->assertJsonPath('status', 'authenticated');

        $this->assertSame('new-refresh', SocialAccount::where('provider', 'apple')->firstOrFail()->refresh_token);
    }

    public function test_apple_links_a_verified_private_relay_email_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'abc123@privaterelay.appleid.com']);
        $this->fakeAppleTokenExchange();

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload([
            'identity_token' => $this->appleIdToken(['email' => 'abc123@privaterelay.appleid.com', 'is_private_email' => 'true']),
        ]))->assertOk()->assertJsonPath('status', 'authenticated');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'apple']);
    }

    public function test_apple_accepts_the_raw_or_the_hashed_nonce_and_rejects_a_wrong_one(): void
    {
        $this->fakeAppleTokenExchange();

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload([
            'identity_token' => $this->appleIdToken(['nonce' => 'raw-nonce-123']),
        ]))->assertOk();

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload(['nonce' => 'another-nonce']))
            ->assertUnauthorized()
            ->assertJsonPath('error', 'invalid_social_token');
        $this->postJson('/api/v1/auth/social/apple', $this->applePayload([
            'identity_token' => $this->signOidcToken([
                'iss' => 'https://appleid.apple.com', 'aud' => 'hu.booker.app', 'sub' => 'apple-sub-1', 'email' => 'a@example.com',
                'exp' => now()->addMinutes(10)->getTimestamp(),
            ]),
        ]))->assertUnauthorized();
    }

    public function test_an_apple_identity_token_cannot_be_replayed(): void
    {
        $this->fakeAppleTokenExchange();
        $payload = $this->applePayload();

        $this->postJson('/api/v1/auth/social/apple', $payload)->assertOk();
        $this->postJson('/api/v1/auth/social/apple', $payload)->assertUnauthorized();
    }

    public function test_an_apple_token_for_another_app_is_rejected(): void
    {
        $this->fakeAppleTokenExchange();

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload(['identity_token' => $this->appleIdToken(['aud' => 'com.someone.else'])]))
            ->assertUnauthorized();
    }

    public function test_a_failed_apple_code_exchange_is_rejected(): void
    {
        $this->fakeAppleTokenExchange(status: 400);
        $this->postJson('/api/v1/auth/social/apple', $this->applePayload())->assertUnauthorized();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_apple_unavailable_during_the_code_exchange_gives_a_503(): void
    {
        $this->fakeOidcJwks([self::APPLE_TOKEN_URL => Http::response('', 503)]);

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload())
            ->assertStatus(503)
            ->assertJsonPath('error', 'social_provider_unavailable');
    }

    public function test_the_code_must_belong_to_the_same_apple_user(): void
    {
        $this->fakeAppleTokenExchange(sub: 'someone-else');

        $this->postJson('/api/v1/auth/social/apple', $this->applePayload())->assertUnauthorized();
    }

    public function test_apple_requires_all_its_fields(): void
    {
        $this->postJson('/api/v1/auth/social/apple', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_token', 'nonce', 'authorization_code']);
    }

    // ---------- közös ----------

    public function test_a_disabled_or_unknown_provider_is_a_404(): void
    {
        config(['login.methods.google' => false]);
        $this->postJson('/api/v1/auth/social/google', ['id_token' => 'x'])->assertNotFound();

        config(['services.google.mobile_client_ids' => [], 'services.google.client_id' => null, 'login.methods.google' => true]);
        $this->postJson('/api/v1/auth/social/google', ['id_token' => 'x'])->assertNotFound();

        $this->postJson('/api/v1/auth/social/twitter', ['token' => 'x'])->assertNotFound();
    }

    public function test_the_token_field_is_required(): void
    {
        $this->postJson('/api/v1/auth/social/google', [])->assertUnprocessable()->assertJsonValidationErrors('id_token');
        $this->postJson('/api/v1/auth/social/facebook', [])->assertUnprocessable()->assertJsonValidationErrors('access_token');
    }

    public function test_social_login_is_throttled_per_ip(): void
    {
        $this->fakeOidcJwks();

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/auth/social/google', ['id_token' => 'garbage'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/social/google', ['id_token' => 'garbage'])->assertTooManyRequests();
    }

    public function test_the_registration_completion_is_throttled_like_the_web_route(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/social/complete', ['registration_token' => str_repeat('a', 64)])->assertStatus(410);
        }

        $this->postJson('/api/v1/auth/social/complete', ['registration_token' => str_repeat('a', 64)])->assertTooManyRequests();
    }
}
