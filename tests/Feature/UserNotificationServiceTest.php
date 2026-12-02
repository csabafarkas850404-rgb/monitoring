<?php

namespace Tests\Feature;

use App\Jobs\BroadcastNotificationJob;
use App\Jobs\SendNotificationPushJob;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\ForgetsPresence;
use Tests\Concerns\HoldsRealtimeSubscriptions;
use Tests\TestCase;

class UserNotificationServiceTest extends TestCase
{
    use ForgetsPresence, HoldsRealtimeSubscriptions, RefreshDatabase;

    private UserNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(UserNotificationService::class);
    }

    protected function tearDown(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $n) => $n->delete());

        // A getUnreadCount() a számlálót Redisbe cache-eli - a user id-k
        // tesztenként újrahasznosulnak, egy itt maradt kulcs egy későbbi
        // teszt állítását rontaná el (a DB-t a parent::tearDown() görgeti
        // vissza, itt még olvasható).
        foreach (User::pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    public function test_send_to_user_persists_a_notification(): void
    {
        $user = User::factory()->create();

        $notification = $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/chat', null);

        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame('Cím', $notification->title);
        $this->assertSame('Szöveg', $notification->body);
        $this->assertSame('/chat', $notification->url);
        $this->assertNull($notification->read_at);
    }

    public function test_a_new_notification_resets_the_unread_badge_in_the_recipients_region(): void
    {
        Config::set('region-guard.region', 'EU');
        // Ugyanaz a szerver, mint a "default", de más DB index - lásd
        // ChatServiceRegionRoutingTest ugyanezt a mintát.
        Config::set('database.redis.region_us.host', config('database.redis.default.host'));
        Config::set('database.redis.region_us.database', 6);
        Config::set('database.redis.region_us_pubsub.host', config('database.redis.default.host'));
        $recipient = User::factory()->create();
        UserRegion::create(['user_id' => $recipient->id, 'region_code' => 'US', 'switched_at' => now()]);
        $badgeKey = "notifications:unread_count:{$recipient->id}";
        Redis::connection('region_us')->setex($badgeKey, 60, 0);

        try {
            $this->service->sendToUser($recipient, UserNotificationService::TYPE_NEW_MATCH, 'Új match', 'x');

            $this->assertNull(Redis::connection('region_us')->get($badgeKey));
        } finally {
            Redis::connection('region_us')->del($badgeKey);
        }
    }

    public function test_get_for_user_returns_only_that_users_notifications_newest_first(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $first = $this->service->sendToUser($userA, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Első', 'x');
        usleep(2000);
        $second = $this->service->sendToUser($userA, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Második', 'x');
        $this->service->sendToUser($userB, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Másiké', 'x');

        $list = $this->service->getForUser($userA->id);

        $this->assertCount(2, $list);
        $this->assertSame($second->sort_key, $list->first()->sort_key);
        $this->assertSame($first->sort_key, $list->last()->sort_key);
    }

    public function test_unread_count_and_mark_as_read(): void
    {
        $user = User::factory()->create();
        $n1 = $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'A', 'x');
        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'B', 'x');

        $this->assertSame(2, $this->service->getUnreadCount($user->id));

        $this->service->markAsRead($user->id, $n1->sort_key);

        $this->assertSame(1, $this->service->getUnreadCount($user->id));
    }

    public function test_mark_all_as_read(): void
    {
        $user = User::factory()->create();
        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'A', 'x');
        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'B', 'x');

        $this->service->markAllAsRead($user->id);

        $this->assertSame(0, $this->service->getUnreadCount($user->id));
    }

    /**
     * A MatchController::markSeen() a consume után rögtön a számlálót kéri -
     * a maradékot a már beolvasott lapból cache-eljük, nem olvassuk újra.
     */
    public function test_consuming_a_type_caches_the_remaining_unread_count(): void
    {
        $user = User::factory()->create();
        $matchedA = User::factory()->create();
        $matchedB = User::factory()->create();
        $this->service->sendToUser($user, UserNotificationService::TYPE_NEW_MATCH, 'Új match', 'x', relatedUserId: $matchedA->id);
        $this->service->sendToUser($user, UserNotificationService::TYPE_NEW_MATCH, 'Új match', 'x', relatedUserId: $matchedB->id);
        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Admin', 'x');

        $relatedUserIds = $this->service->consumeUnreadOfType($user->id, UserNotificationService::TYPE_NEW_MATCH);

        $this->assertEqualsCanonicalizing([$matchedA->id, $matchedB->id], $relatedUserIds->all());
        $this->assertSame('1', Redis::get("notifications:unread_count:{$user->id}"));
        $this->assertSame(['Admin'], $this->service->getForUser($user->id)->pluck('title')->all());
    }

    /**
     * A DynamoDB TTL-törlés késleltetett - a lejárt, de fizikailag még
     * meglévő értesítés ne jelenjen meg, és ne számítson olvasatlannak.
     */
    public function test_expired_notifications_are_neither_listed_nor_counted(): void
    {
        $user = User::factory()->create();
        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Régi', 'x');

        $this->travel((int) config('notifications.ttl_days') + 1)->days();

        $this->assertCount(0, $this->service->getForUser($user->id));
        $this->assertSame(0, $this->service->getUnreadCount($user->id));
    }

    public function test_send_to_all_users_dispatches_the_broadcast_job(): void
    {
        Bus::fake();

        $this->service->sendToAllUsers(UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/chat', 42);

        Bus::assertDispatched(
            BroadcastNotificationJob::class,
            fn (BroadcastNotificationJob $job) => $job->type === UserNotificationService::TYPE_ADMIN_MESSAGE
                && $job->title === 'Cím'
                && $job->body === 'Szöveg'
                && $job->url === '/chat'
                && $job->senderAdminId === 42,
        );
    }

    public function test_a_notification_not_received_live_queues_a_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $user = User::factory()->create();
        $this->forgetPresence($user->id);
        Queue::fake([SendNotificationPushJob::class]);

        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/chat');

        Queue::assertPushed(
            SendNotificationPushJob::class,
            fn (SendNotificationPushJob $job) => $job->recipientId === $user->id && $job->title === 'Cím',
        );
    }

    /**
     * Egy broadcast-lapon csak az a kliens-osztály kap push-t, amelynek a csatornáját
     * egyetlen booker-node sem kapta meg - lásd App\Services\OfflinePushDispatcher.
     */
    public function test_a_broadcast_page_queues_pushes_per_client_class_not_reached_live(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $connectedUser = User::factory()->create();
        $offlineUser = User::factory()->create();
        $this->forgetPresence($offlineUser->id, $connectedUser->id);
        $this->holdRealtimeSubscription(config('notifications.notify_channel_prefix').$connectedUser->id);
        Queue::fake([SendNotificationPushJob::class]);

        $this->service->sendToUsers(collect([$connectedUser->id, $offlineUser->id]), UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg');

        $this->holdRealtimeSubscription(config('notifications.notify_channel_prefix').$connectedUser->id.':app');
        $this->service->sendToUsers(collect([$connectedUser->id]), UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg');

        // A csak webes kapcsolat a mobil pusht nem nyomja el; a mindkét osztályban élő user nem kap pusht.
        Queue::assertPushed(SendNotificationPushJob::class, 2);
        Queue::assertPushed(SendNotificationPushJob::class, fn (SendNotificationPushJob $job) => $job->recipientId === $offlineUser->id && $job->platforms === ['web', 'ios', 'android']);
        Queue::assertPushed(SendNotificationPushJob::class, fn (SendNotificationPushJob $job) => $job->recipientId === $connectedUser->id && $job->platforms === ['ios', 'android']);
    }
}
