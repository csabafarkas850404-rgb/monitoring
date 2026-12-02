<?php

namespace Tests\Feature\Push;

use App\Models\DynamoFcmToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A DynamoFcmToken egy DynamoDB modell (lásd app/Models/DynamoFcmToken.php) - ezek a
 * tesztek a helyi DynamoDB Local ellen futnak (nem sqlite/mock), ugyanúgy,
 * ahogy a User/BillingAccount tesztek a valódi (teszt-környezetben sqlite)
 * relációs DB-t is használják. A tábla létrehozását a setUp() önmagában
 * elintézi (idempotens), nem kell előtte kézzel futtatni az artisan parancsot.
 */
class FcmTokenTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] a teszt által létrehozott tokenek, hogy tearDown-ban töröljük őket */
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

    private function uniqueToken(string $prefix = 'token'): string
    {
        $token = $prefix.'-'.Str::uuid();
        $this->createdTokens[] = $token;

        return $token;
    }

    public function test_it_registers_a_new_token(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();

        $fcmToken = DynamoFcmToken::register($user->id, $token, 'ios');

        $this->assertSame($token, $fcmToken->token);
        $this->assertSame($user->id, $fcmToken->user_id);
        $this->assertSame('ios', $fcmToken->platform);
        $this->assertNotNull($fcmToken->last_used_at);

        $this->assertNotNull(DynamoFcmToken::find($token));
    }

    public function test_re_registering_by_the_same_user_updates_the_row_instead_of_duplicating(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();

        DynamoFcmToken::register($user->id, $token, 'web');
        $first = Carbon::parse(DynamoFcmToken::find($token)->last_used_at);

        sleep(1);
        DynamoFcmToken::register($user->id, $token, 'web');
        $second = Carbon::parse(DynamoFcmToken::find($token)->last_used_at);

        $this->assertTrue($second->greaterThan($first));
        $this->assertSame(1, DynamoFcmToken::where('user_id', $user->id)->withIndex('user_id-index')->get()->count());
    }

    public function test_registering_an_existing_token_under_a_different_user_transfers_ownership(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $token = $this->uniqueToken();

        DynamoFcmToken::register($userA->id, $token, 'web');
        DynamoFcmToken::register($userB->id, $token, 'web');

        $fcmToken = DynamoFcmToken::find($token);
        $this->assertSame($userB->id, $fcmToken->user_id);

        $aTokens = DynamoFcmToken::where('user_id', $userA->id)->withIndex('user_id-index')->get();
        $this->assertCount(0, $aTokens);
    }

    public function test_user_id_index_returns_all_tokens_for_a_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $tokenOne = $this->uniqueToken();
        $tokenTwo = $this->uniqueToken();
        $otherToken = $this->uniqueToken();

        DynamoFcmToken::register($user->id, $tokenOne, 'web');
        DynamoFcmToken::register($user->id, $tokenTwo, 'ios');
        DynamoFcmToken::register($otherUser->id, $otherToken, 'web');

        $tokens = DynamoFcmToken::where('user_id', $user->id)
            ->withIndex('user_id-index')
            ->get()
            ->pluck('token');

        $this->assertCount(2, $tokens);
        $this->assertTrue($tokens->contains($tokenOne));
        $this->assertTrue($tokens->contains($tokenTwo));
        $this->assertFalse($tokens->contains($otherToken));
    }

    public function test_deleting_a_user_removes_their_fcm_tokens(): void
    {
        $user = User::factory()->create();
        $token = $this->uniqueToken();

        DynamoFcmToken::register($user->id, $token, 'web');
        $this->assertNotNull(DynamoFcmToken::find($token));

        $user->delete();

        $this->assertNull(DynamoFcmToken::find($token));
    }
}
