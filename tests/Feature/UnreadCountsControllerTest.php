<?php

namespace Tests\Feature;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class UnreadCountsControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @var int[] a teszt által létrehozott userId-k, hogy a Redis-számlálóikat tearDown-ban töröljük */
    private array $usedUserIds = [];

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn ($m) => $m->delete());
        DynamoUserMatch::all()->each(fn ($m) => $m->delete());
        DynamoUserNotification::all()->each(fn ($n) => $n->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("chat:unread_count:{$userId}", "notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $this->usedUserIds[] = $user->id;

        return $user;
    }

    public function test_a_guest_gets_401(): void
    {
        $this->getJson('/unread-counts')->assertUnauthorized();
    }

    public function test_it_returns_the_unread_message_and_notification_counts_and_caches_them(): void
    {
        $sender = $this->user();
        $recipient = $this->user();
        app(MatchesService::class)->createMatch($sender->id, $recipient->id);
        app(ChatService::class)->sendMessage($sender->id, $recipient->id, 'Szia!');
        app(ChatService::class)->sendMessage($sender->id, $recipient->id, 'Mizu?');
        app(UserNotificationService::class)->sendToUser($recipient, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');
        Redis::del("chat:unread_count:{$recipient->id}", "notifications:unread_count:{$recipient->id}");

        $response = $this->actingAs($recipient)->getJson('/unread-counts');

        // Értesítés: az új match és az admin üzenet.
        $response->assertExactJson(['chat' => 2, 'notifications' => 2]);
        $this->assertSame('2', Redis::get("chat:unread_count:{$recipient->id}"));
        $this->assertSame('2', Redis::get("notifications:unread_count:{$recipient->id}"));
    }

    public function test_it_serves_the_cached_counters_without_recounting(): void
    {
        $user = $this->user();
        Redis::setex("chat:unread_count:{$user->id}", 60, 5);
        Redis::setex("notifications:unread_count:{$user->id}", 60, 3);

        $response = $this->actingAs($user)->getJson('/unread-counts');

        $response->assertExactJson(['chat' => 5, 'notifications' => 3]);
    }

    public function test_the_notification_count_follows_the_read_state(): void
    {
        $user = $this->user();
        $service = app(UserNotificationService::class);
        $notification = $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');
        $this->actingAs($user)->getJson('/unread-counts')->assertJsonPath('notifications', 1);

        $service->markAsRead($user->id, $notification->sort_key);

        $this->actingAs($user)->getJson('/unread-counts')->assertJsonPath('notifications', 0);
    }
}
