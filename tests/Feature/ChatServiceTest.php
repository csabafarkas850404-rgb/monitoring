<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Exceptions\NotMatchedException;
use App\Exceptions\UserBlockedException;
use App\Jobs\RecordHybridAuditLogJob;
use App\Jobs\SendChatPushJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserReport;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\Concerns\ForgetsPresence;
use Tests\Concerns\HoldsRealtimeSubscriptions;
use Tests\TestCase;

class ChatServiceTest extends TestCase
{
    use ForgetsPresence, HoldsRealtimeSubscriptions, RefreshDatabase;

    private ChatService $chatService;

    /** @var int[] a teszt által létrehozott userId-k, hogy a Redis unread-count kulcsaikat tearDown-ban töröljük */
    private array $usedUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->chatService = app(ChatService::class);
    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function matchedUsers(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->usedUserIds[] = $userA->id;
        $this->usedUserIds[] = $userB->id;

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        return [$userA, $userB];
    }

    public function test_it_throws_when_users_are_not_matched(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->expectException(NotMatchedException::class);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');
    }

    public function test_it_throws_when_the_recipient_blocked_the_sender(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        app(UserSafetyService::class)->block($userB->id, $userA->id);

        $this->expectException(UserBlockedException::class);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');
    }

    public function test_nobody_can_message_or_read_a_conversation_with_a_suspended_user(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        $userB->forceFill(['suspended_at' => now()])->save();

        try {
            $this->chatService->sendMessage($userA->id, $userB->id, 'Még itt vagy?');
            $this->fail('A felfüggesztett userrel nem lehet üzenni.');
        } catch (NotMatchedException) {
            // elvárt
        }

        $this->expectException(NotMatchedException::class);
        $this->chatService->getConversation($userA->id, $userB->id);
    }

    public function test_the_conversation_works_again_after_the_suspension_is_lifted(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $userB->forceFill(['suspended_at' => now()])->save();
        $this->assertSame([$userB->id], User::suspendedAmong(collect([$userA->id, $userB->id]))->all());

        app(UserSafetyService::class)->unsuspend($userB->id);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Újra itt vagy!');
        $this->assertCount(1, $this->chatService->getConversation($userA->id, $userB->id)['messages']);
    }

    /**
     * A felfüggesztett partner beszélgetése nem nyitható meg és nem jelölhető
     * olvasottra - a felfüggesztés előtt küldött üzenetei ezért se a badge
     * számlálójában, se a GET /chat/unread listában nem lehetnek ott (a
     * számláló korábban beragadt, a lista pedig a szövegüket is kiadta).
     */
    public function test_unread_messages_of_a_suspended_partner_are_hidden_until_the_suspension_is_lifted(): void
    {
        [$user, $suspendedPartner] = $this->matchedUsers();
        $otherPartner = User::factory()->create();
        $this->usedUserIds[] = $otherPartner->id;
        app(MatchesService::class)->createMatch($user->id, $otherPartner->id);
        $this->chatService->sendMessage($suspendedPartner->id, $user->id, 'Felfüggesztés előtt');
        $this->chatService->sendMessage($otherPartner->id, $user->id, 'Másik partner');
        $this->assertSame(2, $this->chatService->getUnreadCount($user->id));
        $safety = app(UserSafetyService::class);

        $safety->suspend(UserReport::create([
            'reporter_id' => $user->id,
            'reported_user_id' => $suspendedPartner->id,
            'reason' => ReportReason::Spam,
        ]), 'spam');

        $this->assertSame(1, $this->chatService->getUnreadCount($user->id));
        $this->assertSame(['Másik partner'], $this->chatService->getUnreadMessages($user->id)->pluck('body')->all());

        $safety->unsuspend($suspendedPartner->id);

        $this->assertSame(2, $this->chatService->getUnreadCount($user->id));
        $this->assertSame(['Felfüggesztés előtt', 'Másik partner'], $this->chatService->getUnreadMessages($user->id)->pluck('body')->all());
    }

    public function test_it_sends_and_retrieves_messages_between_matched_users(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');
        $this->chatService->sendMessage($userB->id, $userA->id, 'Szia, jól vagy?');

        $conversation = $this->chatService->getConversation($userA->id, $userB->id);

        $this->assertCount(2, $conversation['messages']);
        $this->assertSame('Szia!', $conversation['messages']->first()->body);
        $this->assertSame('Szia, jól vagy?', $conversation['messages']->last()->body);
        $this->assertFalse($conversation['has_more']);

        // Ugyanaz a beszélgetés a másik oldalról nézve is.
        $this->assertCount(2, $this->chatService->getConversation($userB->id, $userA->id)['messages']);
    }

    public function test_getting_conversation_before_a_cursor_returns_the_page_preceding_it(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Egy');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Kettő');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Három');

        config(['chat.max_conversation_messages' => 2]);

        $latestPage = $this->chatService->getConversation($userA->id, $userB->id);
        $this->assertSame(['Kettő', 'Három'], $latestPage['messages']->pluck('body')->all());
        $this->assertTrue($latestPage['has_more']);

        $olderPage = $this->chatService->getConversation(
            $userA->id,
            $userB->id,
            $latestPage['messages']->first()->sort_key,
        );
        $this->assertSame(['Egy'], $olderPage['messages']->pluck('body')->all());
        $this->assertFalse($olderPage['has_more']);
    }

    /**
     * A számláló-növelés (incrementUnreadCount) korábban vakon Redis::incr-t
     * hívott - ha a kulcs időközben lejárt (TTL), de a valóságban már 1-nél
     * több olvasatlan üzenet volt, ez tévesen 1-re "reinicializálta" volna a
     * számlálót. A javítás után egy lejárt/hiányzó kulcsnál a GSI alapján
     * számol újra (ami a most küldött üzenetet is tartalmazza).
     */
    public function test_unread_count_stays_correct_even_if_the_redis_key_expired_between_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 1');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 2');
        $this->assertSame(2, $this->chatService->getUnreadCount($userB->id));

        // Szimuláljuk a Redis kulcs lejártát (TTL) anélkül, hogy a valódi
        // olvasatlan üzenetek eltűnnének a DynamoDB-ből.
        Redis::del("chat:unread_count:{$userB->id}");

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 3');

        // Helyes eredmény: mind a 3 olvasatlan (NEM 1, amit egy vak incr()
        // adott volna egy nemrég "üresen" talált kulcsra).
        $this->assertSame(3, $this->chatService->getUnreadCount($userB->id));
        $this->assertSame('3', Redis::get("chat:unread_count:{$userB->id}"));
    }

    public function test_get_unread_messages_returns_only_the_recipients_unread_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'A-tól B-nek');
        $this->chatService->sendMessage($userB->id, $userA->id, 'B-től A-nak');

        $bUnread = $this->chatService->getUnreadMessages($userB->id);
        $this->assertCount(1, $bUnread);
        $this->assertSame('A-tól B-nek', $bUnread->first()->body);

        $aUnread = $this->chatService->getUnreadMessages($userA->id);
        $this->assertCount(1, $aUnread);
        $this->assertSame('B-től A-nak', $aUnread->first()->body);
    }

    /**
     * A DynamoDB TTL-törlés késleltetett (DynamoDB Local egyáltalán nem is
     * töröl) - a lejárt, de fizikailag még meglévő üzenet se a
     * beszélgetésben, se az olvasatlanok között ne jelenjen meg.
     */
    public function test_expired_messages_are_hidden_before_dynamodb_deletes_them(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Lejárt');

        $this->travel((int) config('chat.message_ttl_seconds') + 1)->seconds();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Friss');

        $conversation = $this->chatService->getConversation($userB->id, $userA->id);
        $this->assertSame(['Friss'], $conversation['messages']->pluck('body')->all());
        $this->assertSame(['Friss'], $this->chatService->getUnreadMessages($userB->id)->pluck('body')->all());
    }

    public function test_unread_count_reflects_sent_messages_and_is_cached_in_redis(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->assertSame(0, $this->chatService->getUnreadCount($userB->id));

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 1');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 2');

        $this->assertSame(2, $this->chatService->getUnreadCount($userB->id));
        $this->assertSame('2', Redis::get("chat:unread_count:{$userB->id}"));
        // A növelés a lejáratot is megtartja - lejárat nélkül a kulcs örökre
        // a Redisben maradna.
        $this->assertGreaterThan(0, Redis::ttl("chat:unread_count:{$userB->id}"));
    }

    /**
     * A számláló a legrégebbi olvasatlan üzenet lejártáig él: utána újra kell
     * számolni, mert a lejárt üzenet már nem olvasatlan.
     */
    public function test_the_unread_counter_lives_until_the_oldest_unread_message_expires(): void
    {
        $this->freezeSecond();
        [$userA, $userB] = $this->matchedUsers();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet');
        $this->travel(600)->seconds();
        Redis::del("chat:unread_count:{$userB->id}");

        $this->assertSame(1, $this->chatService->getUnreadCount($userB->id));

        $this->assertEqualsWithDelta((int) config('chat.message_ttl_seconds') - 600, Redis::ttl("chat:unread_count:{$userB->id}"), 5);
    }

    public function test_without_unread_messages_the_counter_is_cached_for_the_message_ttl(): void
    {
        [, $userB] = $this->matchedUsers();

        $this->assertSame(0, $this->chatService->getUnreadCount($userB->id));

        $this->assertEqualsWithDelta((int) config('chat.message_ttl_seconds'), Redis::ttl("chat:unread_count:{$userB->id}"), 5);
    }

    public function test_a_new_message_increments_the_counter_without_extending_its_lifetime(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        Redis::setex("chat:unread_count:{$userB->id}", 100, 1);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet');

        $this->assertSame('2', Redis::get("chat:unread_count:{$userB->id}"));
        $this->assertLessThanOrEqual(100, Redis::ttl("chat:unread_count:{$userB->id}"));
    }

    public function test_dissolving_the_match_drops_the_unread_counter_of_the_recipient(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 1');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 2');
        $this->assertSame(2, $this->chatService->getUnreadCount($userB->id));

        DynamoUserMatch::dissolveBetween($userA->id, $userB->id);

        $this->assertNull(Redis::get("chat:unread_count:{$userB->id}"));
        $this->assertSame(0, $this->chatService->getUnreadCount($userB->id));
    }

    public function test_mark_conversation_as_read_clears_unread_state(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 1');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet 2');
        $this->assertSame(2, $this->chatService->getUnreadCount($userB->id));

        $markedCount = $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $this->assertSame(2, $markedCount);
        $this->assertSame(0, $this->chatService->getUnreadCount($userB->id));
        $this->assertCount(0, $this->chatService->getUnreadMessages($userB->id));

        // A küldő (A) oldali olvasatlan-állapotát nem érinti B olvasása.
        $conversation = $this->chatService->getConversation($userA->id, $userB->id);
        $this->assertTrue($conversation['messages']->every(fn (DynamoMessage $m) => empty($m->unread_recipient_id)));
    }

    public function test_marking_one_conversation_as_read_leaves_the_other_conversations_unread(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $userC = User::factory()->create();
        $this->usedUserIds[] = $userC->id;
        app(MatchesService::class)->createMatch($userC->id, $userB->id);
        $this->chatService->sendMessage($userA->id, $userB->id, 'A-tól');
        $this->chatService->sendMessage($userC->id, $userB->id, 'C-től');

        $markedCount = $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $this->assertSame(1, $markedCount);
        $this->assertSame(['C-től'], $this->chatService->getUnreadMessages($userB->id)->pluck('body')->all());
    }

    public function test_marking_an_already_read_conversation_as_read_again_is_a_no_op(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Üzenet');
        $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $secondMarkCount = $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $this->assertSame(0, $secondMarkCount);
    }

    /**
     * Ez a ChatController::overview() N+1-jét (matchenkénti külön DynamoMessage
     * Query) váltja ki: a match mindkét oldali rekordján denormalizálva
     * tárolt "utolsó üzenet" előnézet. Fontos, hogy ez a Bus::fake()-kel itt
     * is ellenőrzött módon NE generáljon audit log bejegyzést (lásd DynamoUserMatch
     * model docblockja) - ez csak megjelenítési gyorsítótár, nem a match
     * saját, auditálandó állapotváltozása.
     */
    public function test_sending_a_message_updates_the_last_message_preview_on_both_match_sides_without_auditing(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        Bus::fake();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        $senderSideMatch = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);
        $recipientSideMatch = DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]);

        $this->assertSame('Szia!', $senderSideMatch->last_message_body);
        $this->assertSame($userA->id, $senderSideMatch->last_message_sender_id);
        $this->assertFalse((bool) $senderSideMatch->last_message_read);

        $this->assertSame('Szia!', $recipientSideMatch->last_message_body);
        $this->assertSame($userA->id, $recipientSideMatch->last_message_sender_id);
        $this->assertFalse((bool) $recipientSideMatch->last_message_read);

        Bus::assertNotDispatched(RecordHybridAuditLogJob::class);
    }

    /**
     * A booker-node csak a nála csatlakozott userek csatornájára iratkozik
     * fel: ha a PUBLISH-t senki nem kapta meg, a címzettnek nincs élő
     * websocketje, ő push-t kap - lásd App\Services\OfflinePushDispatcher.
     */
    public function test_sending_a_message_to_a_recipient_without_a_live_connection_queues_a_chat_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        [$userA, $userB] = $this->matchedUsers();
        $this->forgetPresence($userB->id);
        Queue::fake([SendChatPushJob::class]);

        $message = $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Queue::assertPushed(
            SendChatPushJob::class,
            fn (SendChatPushJob $job) => $job->senderId === $userA->id
                && $job->recipientId === $userB->id
                && $job->matchId === $message->match_id
                && $job->platforms === ['web', 'ios', 'android'],
        );
    }

    /**
     * Egy nyitva felejtett böngészőlap (webes websocket) csak a webes pusht
     * váltja ki, a telefonét nem nyomja el.
     */
    public function test_a_live_web_connection_does_not_suppress_the_mobile_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        [$userA, $userB] = $this->matchedUsers();
        $this->forgetPresence($userB->id);
        $this->holdRealtimeSubscription(config('chat.notify_channel_prefix').$userB->id);
        Queue::fake([SendChatPushJob::class]);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === ['ios', 'android']);
    }

    /**
     * Az app-osztály csatornáján (előtérben lévő app) lévő feliratkozó a
     * mobil pusht fojtja el, a webest nem.
     */
    public function test_a_foreground_app_connection_suppresses_only_the_mobile_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        [$userA, $userB] = $this->matchedUsers();
        $this->forgetPresence($userB->id);
        $this->holdRealtimeSubscription(config('chat.notify_channel_prefix').$userB->id.':app');
        Queue::fake([SendChatPushJob::class]);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === ['web']);
    }

    public function test_sending_a_message_received_by_both_client_classes_queues_no_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        [$userA, $userB] = $this->matchedUsers();
        $this->holdRealtimeSubscription(config('chat.notify_channel_prefix').$userB->id);
        $this->holdRealtimeSubscription(config('chat.notify_channel_prefix').$userB->id.':app');
        Queue::fake([SendChatPushJob::class]);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Queue::assertNotPushed(SendChatPushJob::class);
    }

    public function test_a_newer_message_overwrites_the_last_message_preview(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Első');
        $this->chatService->sendMessage($userB->id, $userA->id, 'Második');

        $match = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);

        $this->assertSame('Második', $match->last_message_body);
        $this->assertSame($userB->id, $match->last_message_sender_id);
    }

    public function test_marking_a_conversation_as_read_updates_the_last_message_preview_on_both_sides(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');
        $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $senderSideMatch = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);
        $recipientSideMatch = DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]);

        $this->assertTrue((bool) $senderSideMatch->last_message_read);
        $this->assertTrue((bool) $recipientSideMatch->last_message_read);
    }

    /**
     * Két, közel egyszerre küldött üzenetnél a később beérkező előnézet-írás
     * lehet a régebbi üzeneté - az nem írhatja felül az újabbat.
     */
    public function test_an_older_message_does_not_overwrite_a_newer_last_message_preview(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $this->freezeTime();

        $this->travel(10)->seconds();
        $newer = $this->chatService->sendMessage($userB->id, $userA->id, 'Újabb');
        $this->travel(-5)->seconds();
        $this->chatService->sendMessage($userA->id, $userB->id, 'Régebbi');

        foreach ([[$userA->id, $userB->id], [$userB->id, $userA->id]] as [$userId, $matchedUserId]) {
            $match = DynamoUserMatch::find(['user_id' => $userId, 'matched_user_id' => $matchedUserId]);
            $this->assertSame('Újabb', $match->last_message_body);
            $this->assertSame($newer->sort_key, $match->last_message_id);
        }
    }

    /**
     * B már válaszolt, mielőtt A üzenetét olvasottnak jelölte (pl. a
     * real-time esemény feldolgozása a válasz után futott le) - B olvasása
     * nem jelölheti olvasottnak B saját, A által még nem olvasott válaszának
     * előnézetét.
     */
    public function test_marking_as_read_does_not_mark_a_newer_reply_preview_as_read(): void
    {
        [$userA, $userB] = $this->matchedUsers();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');
        $this->chatService->sendMessage($userB->id, $userA->id, 'Szia, mi újság?');
        $markedCount = $this->chatService->markConversationAsRead($userB->id, $userA->id);

        $this->assertSame(1, $markedCount);
        $match = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);
        $this->assertSame('Szia, mi újság?', $match->last_message_body);
        $this->assertFalse((bool) $match->last_message_read);
    }

    public function test_the_last_message_preview_is_truncated_but_the_message_is_not(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $body = str_repeat('a', 2000);

        $message = $this->chatService->sendMessage($userA->id, $userB->id, $body);

        $match = DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]);
        $this->assertSame(str_repeat('a', 200).'...', $match->last_message_body);
        $this->assertSame($body, $this->chatService->getConversation($userB->id, $userA->id)['messages']->first()->body);
        $this->assertSame($message->sort_key, $match->last_message_id);
    }

    public function test_sending_a_message_does_not_recreate_a_missing_recipient_match_row(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id])->delete();
        Log::spy();

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        $this->assertNull(DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]));
        $this->assertSame('Szia!', DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id])->last_message_body);
        Log::shouldHaveReceived('warning')->with('updateLastMessagePreview: recipient match not found', Mockery::on(
            fn (array $context) => $context['user_id'] === $userB->id && $context['matched_user_id'] === $userA->id,
        ));
    }

    public function test_getting_conversation_after_a_cursor_returns_only_newer_messages(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $known = $this->chatService->sendMessage($userA->id, $userB->id, 'Egy');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Kettő');
        $this->chatService->sendMessage($userB->id, $userA->id, 'Három');

        $newer = $this->chatService->getConversation($userB->id, $userA->id, afterMessageId: $known->sort_key);

        $this->assertSame(['Kettő', 'Három'], $newer['messages']->pluck('body')->all());
        $this->assertFalse($newer['has_more']);
    }

    /**
     * Ha a kurzor óta egy lapnyinál több üzenet jött, a LEGÚJABB lapot adja
     * (has_more jelzi a hézagot) - nem a kurzor utáni első lapot.
     */
    public function test_getting_conversation_after_a_cursor_returns_the_newest_page_when_more_arrived(): void
    {
        [$userA, $userB] = $this->matchedUsers();
        $known = $this->chatService->sendMessage($userA->id, $userB->id, 'Egy');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Kettő');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Három');
        $this->chatService->sendMessage($userA->id, $userB->id, 'Négy');
        config(['chat.max_conversation_messages' => 2]);

        $newer = $this->chatService->getConversation($userB->id, $userA->id, afterMessageId: $known->sort_key);

        $this->assertSame(['Három', 'Négy'], $newer['messages']->pluck('body')->all());
        $this->assertTrue($newer['has_more']);
    }
}
