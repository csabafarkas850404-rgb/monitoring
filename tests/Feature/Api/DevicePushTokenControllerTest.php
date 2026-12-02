<?php

namespace Tests\Feature\Api;

use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * POST/DELETE /api/v1/devices/push-token és a kijelentkezés push-token
 * takarítása (POST /api/v1/auth/logout).
 */
class DevicePushTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $createdTokens = [];

    protected function tearDown(): void
    {
        foreach ($this->createdTokens as $token) {
            DynamoFcmToken::find($token)?->delete();
        }

        parent::tearDown();
    }

    private function uniqueToken(): string
    {
        return $this->createdTokens[] = 'token-'.Str::uuid();
    }

    private function accessTokenFor(User $user): string
    {
        return app(JwtService::class)->generate($user, (string) Str::uuid())->token;
    }

    public function test_it_registers_an_ios_and_an_android_token_for_the_user(): void
    {
        $user = User::factory()->create();
        $ios = $this->uniqueToken();
        $android = $this->uniqueToken();
        $accessToken = $this->accessTokenFor($user);

        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $ios, 'platform' => 'ios'])->assertNoContent();
        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $android, 'platform' => 'android'])->assertNoContent();

        $this->assertSame('ios', DynamoFcmToken::find($ios)->platform);
        $this->assertSame($user->id, (int) DynamoFcmToken::find($ios)->user_id);
        $this->assertSame('android', DynamoFcmToken::find($android)->platform);
    }

    public function test_registering_an_existing_token_moves_it_to_the_current_user(): void
    {
        $previousOwner = User::factory()->create();
        $user = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($previousOwner->id, $token, 'android');

        $this->withToken($this->accessTokenFor($user))->postJson('/api/v1/devices/push-token', ['token' => $token, 'platform' => 'android'])->assertNoContent();

        $this->assertSame($user->id, (int) DynamoFcmToken::find($token)->user_id);
    }

    public function test_registering_validates_the_token_and_the_platform(): void
    {
        $accessToken = $this->accessTokenFor(User::factory()->create());

        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token', 'platform']);
        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => 'abc', 'platform' => 'web'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['platform']);
        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => str_repeat('a', 513), 'platform' => 'ios'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_it_deletes_the_users_own_token_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $token, 'ios');
        $accessToken = $this->accessTokenFor($user);

        $this->withToken($accessToken)->deleteJson('/api/v1/devices/push-token', ['token' => $token])->assertNoContent();
        $this->assertNull(DynamoFcmToken::find($token));

        $this->withToken($accessToken)->deleteJson('/api/v1/devices/push-token', ['token' => $token, 'platform' => 'ios'])->assertNoContent();
    }

    public function test_it_does_not_delete_another_users_token(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($owner->id, $token, 'ios');

        $this->withToken($this->accessTokenFor($other))->deleteJson('/api/v1/devices/push-token', ['token' => $token])->assertNoContent();

        $this->assertNotNull(DynamoFcmToken::find($token));
    }

    public function test_deleting_requires_a_token(): void
    {
        $this->withToken($this->accessTokenFor(User::factory()->create()))->deleteJson('/api/v1/devices/push-token')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_both_endpoints_require_an_access_token(): void
    {
        $this->postJson('/api/v1/devices/push-token', ['token' => 'abc', 'platform' => 'ios'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_missing');
        $this->deleteJson('/api/v1/devices/push-token', ['token' => 'abc'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_missing');
    }

    public function test_registering_is_forbidden_for_a_suspended_account_but_removing_a_token_is_not(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $token, 'android');
        $accessToken = $this->accessTokenFor($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $this->uniqueToken(), 'platform' => 'android'])
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');
        $this->withToken($accessToken)->deleteJson('/api/v1/devices/push-token', ['token' => $token])->assertNoContent();
        $this->assertNull(DynamoFcmToken::find($token));
    }

    public function test_a_logged_out_access_token_cannot_register_a_token(): void
    {
        $user = User::factory()->create();
        $accessToken = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('access_token');
        $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $this->uniqueToken(), 'platform' => 'ios'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_revoked');
    }

    public function test_registering_is_limited_to_twenty_requests_per_hour_per_user(): void
    {
        $user = User::factory()->create();
        $accessToken = $this->accessTokenFor($user);
        $token = $this->uniqueToken();

        for ($i = 0; $i < 20; $i++) {
            $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $token, 'platform' => 'ios'])->assertNoContent();
        }

        $this->withToken($accessToken)->postJson('/api/v1/devices/push-token', ['token' => $token, 'platform' => 'ios'])
            ->assertStatus(429)
            ->assertJsonPath('error', 'too_many_requests');
    }

    public function test_logout_removes_the_push_token_of_the_device(): void
    {
        $user = User::factory()->create();
        $deviceToken = $this->uniqueToken();
        $otherDeviceToken = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $deviceToken, 'ios');
        DynamoFcmToken::register($user->id, $otherDeviceToken, 'android');

        $this->withToken($this->accessTokenFor($user))->postJson('/api/v1/auth/logout', ['push_token' => $deviceToken])->assertNoContent();

        $this->assertNull(DynamoFcmToken::find($deviceToken));
        $this->assertNotNull(DynamoFcmToken::find($otherDeviceToken));
    }

    public function test_logout_does_not_remove_another_users_push_token(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();
        $victimToken = $this->uniqueToken();
        DynamoFcmToken::register($victim->id, $victimToken, 'ios');

        $this->withToken($this->accessTokenFor($user))->postJson('/api/v1/auth/logout', ['push_token' => $victimToken])->assertNoContent();

        $this->assertNotNull(DynamoFcmToken::find($victimToken));
    }

    public function test_logout_from_all_devices_removes_every_mobile_token_but_keeps_the_web_ones(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $ios = $this->uniqueToken();
        $android = $this->uniqueToken();
        $web = $this->uniqueToken();
        $othersIos = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $ios, 'ios');
        DynamoFcmToken::register($user->id, $android, 'android');
        DynamoFcmToken::register($user->id, $web, 'web');
        DynamoFcmToken::register($other->id, $othersIos, 'ios');

        $this->withToken($this->accessTokenFor($user))->postJson('/api/v1/auth/logout', ['all_devices' => true])->assertNoContent();

        $this->assertNull(DynamoFcmToken::find($ios));
        $this->assertNull(DynamoFcmToken::find($android));
        $this->assertNotNull(DynamoFcmToken::find($web));
        $this->assertNotNull(DynamoFcmToken::find($othersIos));
    }

    public function test_logout_still_succeeds_when_the_push_token_cleanup_fails(): void
    {
        $user = User::factory()->create();
        $deviceToken = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $deviceToken, 'ios');
        DynamoFcmToken::deleting(fn () => throw new RuntimeException('DynamoDB hiba'));
        Exceptions::fake();

        try {
            $this->withToken($this->accessTokenFor($user))->postJson('/api/v1/auth/logout', ['push_token' => $deviceToken])->assertNoContent();
            Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'DynamoDB hiba');
        } finally {
            DynamoFcmToken::flushEventListeners();
        }
    }
}
