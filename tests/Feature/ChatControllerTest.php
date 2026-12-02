<?php

namespace Tests\Feature;

use App\Enums\IllustratedAvatar;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserSafetyService;
use Illuminate\Cache\Events\RetrievingManyKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ChatControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @var int[] a teszt által létrehozott userId-k, hogy a Redis unread-count kulcsaikat tearDown-ban töröljük */
    private array $usedUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.realtime_token_secret' => 'test-secret']);
    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn ($m) => $m->delete());
        DynamoUserMatch::all()->each(fn ($m) => $m->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function matchedUsers(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->usedUserIds[] = $userA->id;
        $this->usedUserIds[] = $userB->id;

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        return [$userA, $userB];
    }

    public function test_the_chat_page_renders_the_endpoints_for_the_client(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/chat');

        $response->assertViewIs('chat.index');
        $response->assertSee(route('chat.overview'));
        $response->assertSee(route('chat.realtime-token'));
    }

    public function test_a_guest_cannot_access_any_chat_endpoint(): void
    {
        $this->getJson('/chat/overview')->assertStatus(401);
    }

    /**
     * A partnerek felfüggesztés-, név- és profil-cache-e egy csoportos
     * olvasással (Redisben egy MGET) jön - a chat-oldal booker-node nélkül
     * 20 mp-enként kéri az áttekintést.
     */
    public function test_the_overview_reads_the_cached_partner_data_in_one_batch(): void
    {
        config(['region-guard.region' => null]);
        [$userA, $userB] = $this->matchedUsers();
        $this->actingAs($userA)->getJson('/chat/overview')->assertOk();
        $this->app->forgetScopedInstances();
        $batchReads = [];
        Event::listen(RetrievingManyKeys::class, function (RetrievingManyKeys $event) use (&$batchReads): void {
            $batchReads[] = $event->keys;
        });

        $this->actingAs($userA)->getJson('/chat/overview')->assertOk()->assertJsonPath('matches.0.user_id', $userB->id);

        $this->assertSame([[
            User::suspendedCacheKey($userB->id),
            User::nameCacheKey($userB->id),
            Profile::cacheKey($userB->id),
        ]], $batchReads);
    }

    public function test_overview_lists_matches_with_no_conversation_yet(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $response = $this->actingAs($userA)->getJson('/chat/overview');

        $response->assertOk();
        $response->assertJsonCount(1, 'matches');
        $response->assertJson([
            'matches' => [
                [
                    'user_id' => $userB->id,
                    'name' => $userB->name,
                    'has_conversation' => false,
                    'last_message' => null,
                    'same_region' => true,
                ],
            ],
        ]);
    }

    /**
     * A booker-node presence-e ma régiónként külön Redis-t feltételez (lásd
     * App\Http\Middleware\EnsureRegionSwitchCooldown, config/region-guard.php)
     * - egy más régióban lévő matchre a kliens (resources/js/chat.js) csak
     * akkor iratkozik fel real-time online-státuszra, ha a `same_region`
     * flag ezt megengedi.
     */
    public function test_overview_marks_a_match_as_same_region_when_region_guard_is_not_configured(): void
    {
        Config::set('region-guard.region', null);
        [$userA, $userB] = $this->matchedUsers();
        UserRegion::create(['user_id' => $userB->id, 'region_code' => 'US', 'switched_at' => now()]);

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['same_region' => true]],
        ]);
    }

    public function test_overview_marks_a_match_as_same_region_when_the_matched_users_region_is_unknown(): void
    {
        Config::set('region-guard.region', 'EU');
        [$userA, $userB] = $this->matchedUsers();

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['same_region' => true]],
        ]);
    }

    public function test_overview_marks_a_match_as_same_region_when_both_users_are_in_the_same_region(): void
    {
        Config::set('region-guard.region', 'EU');
        [$userA, $userB] = $this->matchedUsers();
        UserRegion::create(['user_id' => $userB->id, 'region_code' => 'EU', 'switched_at' => now()]);

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['same_region' => true]],
        ]);
    }

    public function test_overview_marks_a_match_as_cross_region_when_the_matched_user_is_in_a_different_region(): void
    {
        Config::set('region-guard.region', 'EU');
        [$userA, $userB] = $this->matchedUsers();
        UserRegion::create(['user_id' => $userB->id, 'region_code' => 'US', 'switched_at' => now()]);

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['same_region' => false]],
        ]);
    }

    public function test_overview_includes_the_last_message_once_a_conversation_exists(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');

        $response = $this->actingAs($userA)->getJson('/chat/overview');

        $response->assertOk();
        $response->assertJson([
            'matches' => [
                [
                    'has_conversation' => true,
                    'last_message' => ['body' => 'Szia!', 'sender_id' => $userA->id],
                ],
            ],
        ]);
    }

    /**
     * Az előnézet a match rekordon denormalizálva tárolt legutolsó üzenetet
     * mutatja (lásd ChatService::updateLastMessagePreview()) - ennek a
     * legújabb üzenetet kell mutatnia, függetlenül attól, hogy melyik
     * fél küldte azt.
     */
    public function test_overview_reflects_the_newest_message_regardless_of_sender(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');
        app(ChatService::class)->sendMessage($userB->id, $userA->id, 'Szia, jól vagyok!');

        $response = $this->actingAs($userA)->getJson('/chat/overview');

        $response->assertOk();
        $response->assertJson([
            'matches' => [
                [
                    'has_conversation' => true,
                    'last_message' => ['body' => 'Szia, jól vagyok!', 'sender_id' => $userB->id],
                ],
            ],
        ]);
    }

    public function test_overview_shows_the_last_message_as_read_after_marking_the_conversation_as_read(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');

        $this->actingAs($userB)->getJson('/chat/overview')->assertJson([
            'matches' => [['last_message' => ['read' => false]]],
        ]);

        app(ChatService::class)->markConversationAsRead($userB->id, $userA->id);

        $this->actingAs($userB)->getJson('/chat/overview')->assertJson([
            'matches' => [['last_message' => ['read' => true]]],
        ]);
    }

    /**
     * A matchelt userek nevét ChatController::cachedUserNames() cache-eli
     * (lásd ott és User::nameCacheKey()) - ez a teszt kifejezetten azt
     * ellenőrzi, hogy a User::booted() saved() hookja ténylegesen törli a
     * cache-elt bejegyzést névváltozáskor, nem marad a régi név "beragadva".
     */
    public function test_overview_shows_the_matched_users_illustrated_avatar(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $userB->profile->update(['illustrated_avatar_key' => IllustratedAvatar::Male1]);

        $response = $this->actingAs($userA)->getJson('/chat/overview');

        $response->assertJson(['matches' => [['avatar_url' => asset('images/avatars/male-1.svg')]]]);
    }

    public function test_overview_reflects_the_matched_users_name_after_it_changes(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['name' => $userB->name]],
        ]);

        $userB->update(['name' => 'Új Név']);

        $this->actingAs($userA)->getJson('/chat/overview')->assertJson([
            'matches' => [['name' => 'Új Név']],
        ]);
    }

    public function test_realtime_token_returns_a_signed_token_for_the_authenticated_user(): void
    {
        [$userA] = $this->matchedUsers();

        $response = $this->actingAs($userA)->getJson('/chat/realtime-token');

        $response->assertOk();
        $response->assertJsonStructure(['token', 'expires_at']);
    }

    public function test_realtime_token_returns_503_when_the_secret_is_not_configured(): void
    {
        config(['chat.realtime_token_secret' => '']);
        [$userA] = $this->matchedUsers();

        $response = $this->actingAs($userA)->getJson('/chat/realtime-token');

        $response->assertStatus(503);
    }

    public function test_send_and_fetch_messages_between_matched_users(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $send = $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Szia!']);
        $send->assertCreated();
        $send->assertJson(['message' => ['body' => 'Szia!', 'sender_id' => $userA->id]]);

        $fetch = $this->actingAs($userB)->getJson("/chat/{$userA->id}/messages");
        $fetch->assertOk();
        $fetch->assertJsonCount(1, 'messages');
        $fetch->assertJson(['has_more' => false]);
    }

    public function test_messages_before_a_cursor_returns_the_page_preceding_it(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        config(['chat.max_conversation_messages' => 2]);

        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Egy']);
        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Kettő']);
        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Három']);

        $latest = $this->actingAs($userB)->getJson("/chat/{$userA->id}/messages");
        $latest->assertOk();
        $latest->assertJsonCount(2, 'messages');
        $latest->assertJson(['has_more' => true]);
        $this->assertSame(
            ['Kettő', 'Három'],
            array_column($latest->json('messages'), 'body'),
        );

        $oldestLoadedId = $latest->json('messages.0.id');

        $older = $this->actingAs($userB)->getJson("/chat/{$userA->id}/messages?before=".urlencode($oldestLoadedId));
        $older->assertOk();
        $older->assertJsonCount(1, 'messages');
        $older->assertJson(['has_more' => false]);
        $this->assertSame('Egy', $older->json('messages.0.body'));
    }

    public function test_messages_after_the_overview_cursor_returns_only_newer_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Egy']);
        $cursor = $this->actingAs($userB)->getJson('/chat/overview')->json('matches.0.last_message.id');
        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Kettő']);

        $response = $this->actingAs($userB)->getJson("/chat/{$userA->id}/messages?after=".urlencode($cursor));

        $response->assertOk();
        $this->assertSame(['Kettő'], array_column($response->json('messages'), 'body'));
        $response->assertJson(['has_more' => false]);
    }

    public function test_messages_returns_422_when_both_cursors_are_given(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $response = $this->actingAs($userB)->getJson("/chat/{$userA->id}/messages?before=1&after=0");

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['before' => 'A(z) before mező kizárja a(z) after mező megadását.']);
    }

    public function test_send_requires_a_non_empty_body(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $response = $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => '']);

        $response->assertStatus(422);
    }

    public function test_send_is_forbidden_between_unmatched_users(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $response = $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Szia!']);

        $response->assertStatus(403);
    }

    public function test_send_stops_with_429_after_sixty_messages_a_minute(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        for ($message = 0; $message < 60; $message++) {
            $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => ''])->assertStatus(422);
        }

        $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => ''])->assertTooManyRequests();
    }

    public function test_send_is_forbidden_after_a_block(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(UserSafetyService::class)->block($userB->id, $userA->id);

        $response = $this->actingAs($userA)->postJson("/chat/{$userB->id}/messages", ['body' => 'Szia!']);

        $response->assertStatus(403);
    }

    public function test_messages_is_forbidden_between_unmatched_users(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $response = $this->actingAs($userA)->getJson("/chat/{$userB->id}/messages");

        $response->assertStatus(403);
    }

    public function test_mark_read_clears_unread_state(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');

        $response = $this->actingAs($userB)->postJson("/chat/{$userA->id}/read");

        $response->assertOk();
        $response->assertJson(['marked_read' => 1]);
    }

    public function test_unread_lists_only_the_authenticated_users_unread_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');

        $responseB = $this->actingAs($userB)->getJson('/chat/unread');
        $responseB->assertOk();
        $responseB->assertJsonCount(1, 'unread');

        $responseA = $this->actingAs($userA)->getJson('/chat/unread');
        $responseA->assertOk();
        $responseA->assertJsonCount(0, 'unread');
    }
}
