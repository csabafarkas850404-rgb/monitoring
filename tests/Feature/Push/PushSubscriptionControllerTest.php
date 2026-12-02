<?php

namespace Tests\Feature\Push;

use App\Models\DynamoFcmToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PushSubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    private array $createdTokens = [];

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        foreach ($this->createdTokens as $token) {
            DynamoFcmToken::find($token)?->delete();
        }

        parent::tearDown();
    }

    private function uniqueToken(): string
    {
        $token = 'token-'.Str::uuid();
        $this->createdTokens[] = $token;

        return $token;
    }

    public function test_guest_cannot_subscribe(): void
    {
        $response = $this->postJson('/push/subscribe', [
            'token' => $this->uniqueToken(),
        ]);

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_subscribe(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();

        $response = $this->actingAs($user)->postJson('/push/subscribe', [
            'token' => $token,
            'platform' => 'ios',
        ]);

        $response->assertOk()->assertJson(['ok' => true]);

        $fcmToken = DynamoFcmToken::find($token);
        $this->assertNotNull($fcmToken);
        $this->assertSame($user->id, $fcmToken->user_id);
        $this->assertSame('ios', $fcmToken->platform);
    }

    public function test_subscribe_requires_a_token(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/push/subscribe', []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['token']);
    }

    public function test_subscribe_rejects_an_invalid_platform(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/push/subscribe', [
            'token' => $this->uniqueToken(),
            'platform' => 'toaster',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['platform']);
    }

    public function test_user_can_unsubscribe_their_own_token(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($user->id, $token);

        $response = $this->actingAs($user)->postJson('/push/unsubscribe', [
            'token' => $token,
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
        $this->assertNull(DynamoFcmToken::find($token));
    }

    public function test_user_cannot_unsubscribe_someone_elses_token(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($owner->id, $token);

        $response = $this->actingAs($intruder)->postJson('/push/unsubscribe', [
            'token' => $token,
        ]);

        // A válasz "ok" (nem szivárogtatjuk ki, hogy létezik-e a token), de a
        // token ténylegesen VÁLTOZATLAN marad - ez a lényegi ellenőrzés.
        $response->assertOk();
        $fcmToken = DynamoFcmToken::find($token);
        $this->assertNotNull($fcmToken);
        $this->assertSame($owner->id, $fcmToken->user_id);
    }

    public function test_unsubscribing_an_unknown_token_is_a_harmless_no_op(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/push/unsubscribe', [
            'token' => 'never-registered-'.Str::uuid(),
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
    }
}
