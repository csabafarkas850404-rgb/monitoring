<?php

namespace Tests\Feature\Api;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\MatchesService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/chat/overview, /chat/unread, /chat/{user}/messages, POST
 * /chat/{user}/messages és /chat/{user}/read: a webes ChatController
 * megfelelői, közös ChatService mögött.
 */
class ChatControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    /** @var list<int> */
    private array $usedUserIds = [];

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function matchedUsers(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->usedUserIds = [...$this->usedUserIds, $userA->id, $userB->id];

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        return [$userA, $userB];
    }

    public function test_every_chat_endpoint_requires_a_token(): void
    {
        $this->getJson('/api/v1/chat/overview')->assertUnauthorized();
        $this->getJson('/api/v1/chat/unread')->assertUnauthorized();
        $this->getJson('/api/v1/chat/1/messages')->assertUnauthorized();
        $this->postJson('/api/v1/chat/1/messages', ['body' => 'Hi'])->assertUnauthorized();
        $this->postJson('/api/v1/chat/1/read')->assertUnauthorized();
    }

    public function test_the_overview_lists_the_matches_with_the_last_message_and_a_cursor(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => 'Szia!'], $this->bearer($userA))->assertCreated();

        $this->getJson('/api/v1/chat/overview', $this->bearer($userA))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $userB->id)
            ->assertJsonPath('data.0.has_conversation', true)
            ->assertJsonPath('data.0.last_message.body', 'Szia!')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_the_overview_is_available_with_an_incomplete_profile_like_the_web_chat_json(): void
    {
        [$userA] = $this->matchedUsers();
        $userA->profile()->delete();
        $this->app->forgetScopedInstances();

        $this->getJson('/api/v1/chat/overview', $this->bearer($userA))->assertOk();
    }

    public function test_a_message_can_be_sent_and_read_back_in_chronological_order(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => 'Első'], $this->bearer($userA))
            ->assertCreated()
            ->assertJsonPath('data.body', 'Első')
            ->assertJsonPath('data.sender_id', $userA->id)
            ->assertJsonPath('data.recipient_id', $userB->id)
            ->assertJsonPath('data.read', false);
        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => 'Második'], $this->bearer($userA))->assertCreated();

        $response = $this->getJson("/api/v1/chat/{$userA->id}/messages", $this->bearer($userB))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'Első')
            ->assertJsonPath('data.1.body', 'Második')
            ->assertJsonPath('meta.has_more', false);

        $this->assertNotFalse(strtotime($response->json('data.0.created_at')));
    }

    public function test_messages_can_be_paged_with_before_and_after(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $ids = [];

        foreach (['egy', 'kettő', 'három'] as $body) {
            $ids[] = $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => $body], $this->bearer($userA))->json('data.id');
            usleep(2000);
        }

        // A '#' az URL-ben töredéket indítana: kódolni kell.
        [$first, $last] = [urlencode($ids[0]), urlencode($ids[2])];

        $this->getJson("/api/v1/chat/{$userB->id}/messages?before={$last}", $this->bearer($userA))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.body', 'kettő');

        $this->getJson("/api/v1/chat/{$userB->id}/messages?after={$first}", $this->bearer($userA))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'kettő');

        $this->getJson("/api/v1/chat/{$userB->id}/messages?before={$last}&after={$first}", $this->bearer($userA))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('before');
    }

    public function test_an_empty_or_too_long_message_is_rejected(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => ''], $this->bearer($userA))
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => str_repeat('a', 2001)], $this->bearer($userA))
            ->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_without_a_match_every_conversation_endpoint_answers_not_matched(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $this->getJson("/api/v1/chat/{$stranger->id}/messages", $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'not_matched');
        $this->postJson("/api/v1/chat/{$stranger->id}/messages", ['body' => 'Szia'], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'not_matched');
        $this->postJson("/api/v1/chat/{$stranger->id}/read", [], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'not_matched');
    }

    public function test_a_blocked_partner_cannot_be_written_to(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(UserSafetyService::class)->block($userB->id, $userA->id);

        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => 'Szia'], $this->bearer($userA))
            ->assertForbidden()
            ->assertJsonPath('error', 'user_blocked');
    }

    public function test_unread_messages_are_listed_and_marked_read_by_the_recipient(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->postJson("/api/v1/chat/{$userB->id}/messages", ['body' => 'Olvasatlan'], $this->bearer($userA))->assertCreated();

        $this->getJson('/api/v1/chat/unread', $this->bearer($userB))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Olvasatlan')
            ->assertJsonPath('data.0.read', false);
        $this->getJson('/api/v1/chat/unread', $this->bearer($userA))->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/v1/chat/{$userA->id}/read", [], $this->bearer($userB))
            ->assertOk()
            ->assertJsonPath('data.marked_read', 1);

        $this->getJson('/api/v1/chat/unread', $this->bearer($userB))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/chat/{$userA->id}/messages", $this->bearer($userB))->assertJsonPath('data.0.read', true);
    }

    public function test_a_suspended_user_is_locked_out_of_the_chat(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $userA->forceFill(['suspended_at' => now()])->save();

        $this->getJson("/api/v1/chat/{$userB->id}/messages", $this->bearer($userA))
            ->assertForbidden()
            ->assertJsonPath('error', 'account_suspended');
    }

    public function test_a_logged_out_access_token_cannot_read_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $headers = $this->bearer($userA);

        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();

        $this->getJson("/api/v1/chat/{$userB->id}/messages", $headers)->assertUnauthorized();
    }
}
