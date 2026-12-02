<?php

namespace Tests\Feature;

use App\Jobs\SendChatPushJob;
use App\Jobs\SendNotificationPushJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\OfflinePushDispatcher;
use App\Services\PresenceService;
use App\Support\RealtimeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\ForgetsPresence;
use Tests\TestCase;

/**
 * A PUBLISH kliens-osztályonkénti (web/app) fogadószáma és a websocket nélküli
 * kliensek HTTP-heartbeatje alapján az OfflinePushDispatcher osztályonként dönt a
 * pushról; a másik régióban élőnek az ottani régió küldi.
 */
class OfflinePushDispatcherTest extends TestCase
{
    use ForgetsPresence, RefreshDatabase;

    /** A "region_us" kapcsolatot a régióközi teszt egy létező szerverre irányítja - csak akkor kell ott is takarítani. */
    private bool $usesRegionUs = false;

    protected function tearDown(): void
    {
        $this->forgetPresence(...User::pluck('id')->all());

        Redis::connection('default')->del(OfflinePushDispatcher::PENDING_KEY);

        if ($this->usesRegionUs) {
            Redis::connection('region_us')->del(OfflinePushDispatcher::PENDING_KEY);
        }

        parent::tearDown();
    }

    private const array ALL_PLATFORMS = ['web', 'ios', 'android'];

    private const array MOBILE_PLATFORMS = ['ios', 'android'];

    public function test_chat_recipient_without_any_live_client_gets_a_push_on_every_platform(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message($sender, $recipient), $this->receivers(0, 0));

        Queue::assertPushed(
            SendChatPushJob::class,
            fn (SendChatPushJob $job) => $job->senderId === $sender->id
                && $job->recipientId === $recipient->id
                && $job->matchId === 'match-1'
                && $job->platforms === self::ALL_PLATFORMS,
        );
    }

    public function test_an_idle_web_connection_does_not_suppress_the_mobile_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(web: 1, app: 0));

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === self::MOBILE_PLATFORMS);
    }

    public function test_a_foreground_app_connection_suppresses_only_the_mobile_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(web: 0, app: 1));

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === ['web']);
    }

    public function test_chat_recipient_live_on_both_clients_gets_no_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(web: 2, app: 1));

        Queue::assertNotPushed(SendChatPushJob::class);
    }

    public function test_a_polling_web_client_suppresses_only_the_web_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        app(PresenceService::class)->heartbeat($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(0, 0));

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === self::MOBILE_PLATFORMS);
    }

    public function test_a_polling_app_client_suppresses_only_the_mobile_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        app(PresenceService::class)->heartbeat($recipient->id, RealtimeClient::App);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(0, 0));

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === ['web']);
    }

    /**
     * A booker-node saját tagjai (pl. egy háttérben maradt, de még nyitott
     * app-socketé) a push-döntésben nem számítanak: azt a PUBLISH fogadószáma
     * már osztályonként lefedi.
     */
    public function test_a_node_presence_member_alone_does_not_suppress_any_push(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        Redis::connection(config('presence.redis_connection'))->zadd(
            config('presence.key_prefix').'live:'.$recipient->id,
            (int) round(microtime(true) * 1000) + 60000,
            'node-instance-1',
        );
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(0, 0));

        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === self::ALL_PLATFORMS);
    }

    public function test_the_mobile_push_can_be_suppressed_while_a_web_client_is_active(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'chat.push_mobile_when_web_active' => false]);
        $recipient = User::factory()->create();
        $this->forgetPresence($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(web: 1, app: 0));
        Queue::assertNotPushed(SendChatPushJob::class);

        // Aktív webes kliens nélkül a mobil push ilyenkor is megy.
        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message(User::factory()->create(), $recipient), $this->receivers(web: 0, app: 0));
        Queue::assertPushed(SendChatPushJob::class, fn (SendChatPushJob $job) => $job->platforms === self::ALL_PLATFORMS);
    }

    public function test_no_push_is_queued_while_push_is_not_configured(): void
    {
        config(['services.firebase.credentials' => null]);
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message($sender, $recipient), $this->receivers(0, 0));

        Queue::assertNotPushed(SendChatPushJob::class);
    }

    public function test_notification_pushes_are_decided_per_recipient_and_client(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $liveEverywhere = User::factory()->create();
        $pollingWeb = User::factory()->create();
        $offline = User::factory()->create();
        $this->forgetPresence($liveEverywhere->id, $pollingWeb->id, $offline->id);
        app(PresenceService::class)->heartbeat($pollingWeb->id);
        Queue::fake([SendNotificationPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForNotifications(
            collect([$this->notification($liveEverywhere), $this->notification($pollingWeb), $this->notification($offline)]),
            [$this->receivers(1, 1), $this->receivers(0, 0), $this->receivers(0, 0)],
            null,
        );

        Queue::assertPushed(SendNotificationPushJob::class, 2);
        Queue::assertNotPushed(SendNotificationPushJob::class, fn (SendNotificationPushJob $job) => $job->recipientId === $liveEverywhere->id);
        Queue::assertPushed(
            SendNotificationPushJob::class,
            fn (SendNotificationPushJob $job) => $job->recipientId === $pollingWeb->id && $job->platforms === self::MOBILE_PLATFORMS,
        );
        Queue::assertPushed(
            SendNotificationPushJob::class,
            fn (SendNotificationPushJob $job) => $job->recipientId === $offline->id
                && $job->platforms === self::ALL_PLATFORMS
                && $job->title === 'Cím'
                && $job->body === 'Szöveg'
                && $job->type === 'admin_message'
                && $job->url === '/notifications'
                && $job->notificationId === '0001#abc',
        );
    }

    public function test_offline_recipient_in_another_region_gets_a_pending_push_request_in_that_region(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        Config::set('region-guard.region', 'EU');
        // Ugyanaz a szerver, mint a "default", de más DB index - lásd
        // ChatServiceRegionRoutingTest.
        Config::set('database.redis.region_us.host', config('database.redis.default.host'));
        Config::set('database.redis.region_us.database', 6);
        Config::set('database.redis.region_us_pubsub.host', config('database.redis.default.host'));
        $this->usesRegionUs = true;
        Redis::connection('region_us')->del(OfflinePushDispatcher::PENDING_KEY);
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        UserRegion::create(['user_id' => $recipient->id, 'region_code' => 'US', 'switched_at' => now()]);
        $this->forgetPresence($recipient->id);
        Queue::fake([SendChatPushJob::class]);

        app(OfflinePushDispatcher::class)->dispatchForChatMessage($this->message($sender, $recipient), $this->receivers(web: 0, app: 1));

        Queue::assertNotPushed(SendChatPushJob::class);
        $this->assertSame(
            [json_encode(['type' => 'chat', 'sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'match_id' => 'match-1', 'platforms' => ['web']])],
            Redis::connection('region_us')->lrange(OfflinePushDispatcher::PENDING_KEY, 0, -1),
        );
    }

    public function test_pending_push_requests_from_another_region_are_queued_by_the_scheduled_command(): void
    {
        Redis::connection('default')->rpush(
            OfflinePushDispatcher::PENDING_KEY,
            json_encode(['type' => 'chat', 'sender_id' => 11, 'recipient_id' => 12, 'match_id' => 'match-9']),
            json_encode(['type' => 'notification', 'recipient_id' => 13, 'title' => 'Cím', 'body' => 'Szöveg', 'notification_type' => 'new_match', 'url' => null, 'notification_id' => '0002#def']),
        );
        Redis::connection('default')->rpush(
            OfflinePushDispatcher::PENDING_KEY,
            json_encode(['type' => 'chat', 'sender_id' => 21, 'recipient_id' => 22, 'match_id' => 'match-8', 'platforms' => ['ios', 'android']]),
        );
        Queue::fake([SendChatPushJob::class, SendNotificationPushJob::class]);

        $this->artisan('push:dispatch-pending')->assertSuccessful();

        // A platformlista nélküli (régi) kérés minden platformot jelent (üres lista).
        Queue::assertPushed(
            SendChatPushJob::class,
            fn (SendChatPushJob $job) => $job->senderId === 11 && $job->recipientId === 12 && $job->matchId === 'match-9' && $job->platforms === [],
        );
        Queue::assertPushed(
            SendChatPushJob::class,
            fn (SendChatPushJob $job) => $job->senderId === 21 && $job->platforms === self::MOBILE_PLATFORMS,
        );
        Queue::assertPushed(
            SendNotificationPushJob::class,
            fn (SendNotificationPushJob $job) => $job->recipientId === 13 && $job->type === 'new_match' && $job->url === null && $job->notificationId === '0002#def' && $job->platforms === [],
        );
        $this->assertSame(0, Redis::connection('default')->llen(OfflinePushDispatcher::PENDING_KEY));
    }

    /**
     * @return array<string, int>
     */
    private function receivers(int $web, int $app): array
    {
        return ['web' => $web, 'app' => $app];
    }

    private function message(User $sender, User $recipient): DynamoMessage
    {
        return new DynamoMessage(['sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'match_id' => 'match-1']);
    }

    private function notification(User $user): DynamoUserNotification
    {
        return new DynamoUserNotification([
            'user_id' => $user->id,
            'sort_key' => '0001#abc',
            'type' => 'admin_message',
            'title' => 'Cím',
            'body' => 'Szöveg',
            'url' => '/notifications',
        ]);
    }
}
