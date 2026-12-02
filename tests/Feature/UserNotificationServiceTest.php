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
use Tests\TestCase;

class UserNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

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

        $notification = $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/subscription', null);

        $this->assertSame($user->id, $notification->user_id);
        $this->assertSame('Cím', $notification->title);
        $this->assertSame('Szöveg', $notification->body);
        $this->assertSame('/subscription', $notification->url);
        $this->assertNull($notification->read_at);
    }

    public function test_a_new_notification_resets_the_unread_badge_in_the_recipients_region(): void
    {
        Config::set('region-guard.region', 'EU');
        // Ugyanaz a szerver, mint a "default", de más DB index.
        Config::set('database.redis.region_us.host', config('database.redis.default.host'));
        Config::set('database.redis.region_us.database', 6);
        $recipient = User::factory()->create();
        UserRegion::create(['user_id' => $recipient->id, 'region_code' => 'US', 'switched_at' => now()]);
        $badgeKey = "notifications:unread_count:{$recipient->id}";
        Redis::connection('region_us')->setex($badgeKey, 60, 0);

        try {
            $this->service->sendToUser($recipient, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Üzenet', 'x');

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

        $this->service->sendToAllUsers(UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/subscription', 42);

        Bus::assertDispatched(
            BroadcastNotificationJob::class,
            fn (BroadcastNotificationJob $job) => $job->type === UserNotificationService::TYPE_ADMIN_MESSAGE
                && $job->title === 'Cím'
                && $job->body === 'Szöveg'
                && $job->url === '/subscription'
                && $job->senderAdminId === 42,
        );
    }

    public function test_a_notification_queues_a_push_when_push_is_configured(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $user = User::factory()->create();
        Queue::fake([SendNotificationPushJob::class]);

        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/subscription');

        Queue::assertPushed(
            SendNotificationPushJob::class,
            fn (SendNotificationPushJob $job) => $job->recipientId === $user->id && $job->title === 'Cím' && $job->platforms === [],
        );
    }

    public function test_no_push_is_queued_when_push_is_not_configured(): void
    {
        config(['services.firebase.credentials' => null]);
        $user = User::factory()->create();
        Queue::fake([SendNotificationPushJob::class]);

        $this->service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg');

        Queue::assertNothingPushed();
    }

    public function test_a_broadcast_page_queues_a_push_per_recipient(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipients = User::factory()->count(2)->create();
        Queue::fake([SendNotificationPushJob::class]);

        $this->service->sendToUsers($recipients->pluck('id'), UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg');

        Queue::assertPushed(SendNotificationPushJob::class, 2);
    }
}
