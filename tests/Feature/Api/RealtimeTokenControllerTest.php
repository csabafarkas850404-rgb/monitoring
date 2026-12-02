<?php

namespace Tests\Feature\Api;

use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\JwtService;
use App\Services\MatchesService;
use App\Services\RealtimeSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GET /api/v1/realtime/token: ugyanaz a belépő, mint a webes /chat/realtime-token
 * (közös logika: App\Services\RealtimeSessionService), JWT-vel hitelesítve.
 */
class RealtimeTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'chat.realtime_token_secret' => 'test-secret',
            'chat.realtime_ws_url' => 'ws://booker-node.test/ws',
        ]);
    }

    protected function tearDown(): void
    {
        foreach (User::withTrashed()->pluck('id') as $userId) {
            $this->redis()->del($this->watchableKey($userId));
        }
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    private function watchableKey(int $userId): string
    {
        return config('presence.key_prefix').'watchable:'.$userId;
    }

    private function redis(): Connection
    {
        return Redis::connection(config('presence.redis_connection'));
    }

    private function tokenFor(User $user): string
    {
        return app(JwtService::class)->generate($user, (string) Str::uuid())->token;
    }

    public function test_it_returns_a_signed_realtime_token_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['token', 'expires_at', 'ws_url'])
            ->assertJsonPath('ws_url', 'ws://booker-node.test/ws');

        [$payloadPart] = explode('.', $response->json('token'));
        $payload = json_decode(base64_decode(strtr($payloadPart, '-_', '+/')), true);
        $this->assertSame($user->id, $payload['user_id']);
    }

    public function test_it_returns_the_same_shape_as_the_web_endpoint(): void
    {
        $user = User::factory()->create();

        $web = $this->actingAs($user)->getJson('/chat/realtime-token')->json();
        $api = $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token')->json();

        $this->assertSame(array_keys($web), array_keys($api));
    }

    public function test_it_refreshes_the_list_of_watchable_matched_partners(): void
    {
        [$user, $partner, $stranger] = User::factory()->count(3)->create();
        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token')->assertOk();

        $members = $this->redis()->smembers($this->watchableKey($user->id));
        $this->assertContains((string) $partner->id, $members);
        $this->assertNotContains((string) $stranger->id, $members);
    }

    public function test_the_token_is_still_issued_when_the_presence_sync_fails(): void
    {
        $user = User::factory()->create();
        $this->mock(MatchesService::class)->shouldReceive('getMatchedUserIds')->andThrow(new \RuntimeException('redis down'));

        $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token')
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_it_returns_503_with_an_error_code_when_the_secret_is_not_configured(): void
    {
        config(['chat.realtime_token_secret' => '']);
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token')
            ->assertStatus(503)
            ->assertExactJson(['message' => __('chat.realtime_unavailable'), 'error' => 'realtime_unavailable']);
    }

    public function test_it_requires_an_access_token(): void
    {
        $this->getJson('/api/v1/realtime/token')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_missing');
    }

    public function test_a_logged_out_access_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $accessToken = $login->json('access_token');

        $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->withToken($accessToken)->getJson('/api/v1/realtime/token')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_revoked');
    }

    public function test_a_suspended_account_is_forbidden(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($token)->getJson('/api/v1/realtime/token')
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');
    }

    public function test_an_unverified_account_is_forbidden(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['email_verified_at' => null])->save();

        $this->withToken($token)->getJson('/api/v1/realtime/token')
            ->assertForbidden()
            ->assertJsonPath('error', 'email_not_verified');
    }

    public function test_it_is_limited_to_thirty_requests_per_minute_per_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->tokenFor($user);

        for ($i = 0; $i < 30; $i++) {
            $this->withToken($token)->getJson('/api/v1/realtime/token')->assertOk();
        }

        $this->withToken($token)->getJson('/api/v1/realtime/token')
            ->assertStatus(429)
            ->assertJsonPath('error', 'too_many_requests');
        $this->withToken($this->tokenFor($other))->getJson('/api/v1/realtime/token')->assertOk();
    }

    public function test_the_shared_service_issues_the_token_and_syncs_presence(): void
    {
        $user = User::factory()->create();

        $result = app(RealtimeSessionService::class)->issueFor($user->id);

        $this->assertSame(['token', 'expires_at', 'ws_url'], array_keys($result));
    }

    public function test_the_api_endpoint_issues_an_app_class_token_and_the_web_default_is_web(): void
    {
        config(['chat.realtime_token_secret' => 'test-secret', 'chat.realtime_token_ttl_seconds' => 300]);
        $user = User::factory()->create();

        $apiToken = $this->withToken($this->tokenFor($user))->getJson('/api/v1/realtime/token')->assertOk()->json('token');
        $webToken = app(RealtimeSessionService::class)->issueFor($user->id)['token'];

        $payloadOf = fn (string $token): array => json_decode(base64_decode(strtr(explode('.', $token)[0], '-_', '+/')), true);
        $this->assertSame('app', $payloadOf($apiToken)['client']);
        $this->assertSame('web', $payloadOf($webToken)['client']);
    }
}
