<?php

namespace Tests\Feature\Api;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/notifications (kurzoros lista), POST /notifications/{id}/read és
 * /read-all, GET /unread-counts és POST /presence/heartbeat: a webes
 * NotificationController / UnreadCountsController / PresenceController
 * megfelelői.
 */
class NotificationControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    /** @var list<int> */
    private array $usedUserIds = [];

    protected function tearDown(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("notifications:unread_count:{$userId}", "chat:unread_count:{$userId}", config('presence.key_prefix').'live:'.$userId);
        }

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function userWithNotifications(int $count): User
    {
        $user = User::factory()->create();
        $this->usedUserIds[] = $user->id;

        foreach (range(1, $count) as $number) {
            app(UserNotificationService::class)->sendToUser($user, 'admin_message', "Cím {$number}", "Szöveg {$number}");
            usleep(2000);
        }

        return $user;
    }

    public function test_every_endpoint_requires_a_token(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/'.urlencode('0000000000000#00000000-0000-0000-0000-000000000000').'/read')->assertUnauthorized();
        $this->getJson('/api/v1/unread-counts')->assertUnauthorized();
        $this->postJson('/api/v1/presence/heartbeat')->assertUnauthorized();
    }

    public function test_the_latest_notifications_come_newest_first_with_a_cursor(): void
    {
        $user = $this->userWithNotifications(3);

        $first = $this->getJson('/api/v1/notifications?limit=2', $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Cím 3')
            ->assertJsonPath('data.1.title', 'Cím 2')
            ->assertJsonPath('data.0.type', 'admin_message')
            ->assertJsonPath('meta.per_page', 2);

        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);
        $this->assertNotFalse(strtotime($first->json('data.0.created_at')));

        $this->getJson('/api/v1/notifications?limit=2&cursor='.urlencode($cursor), $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Cím 1')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_a_malformed_cursor_or_limit_is_a_validation_error(): void
    {
        $user = $this->userWithNotifications(1);

        $this->getJson('/api/v1/notifications?cursor=nem-kurzor', $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->getJson('/api/v1/notifications?limit=500', $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_a_notification_can_be_marked_read_and_disappears(): void
    {
        $user = $this->userWithNotifications(2);
        $id = $this->getJson('/api/v1/notifications', $this->bearer($user))->json('data.0.id');

        $this->postJson('/api/v1/notifications/'.urlencode($id).'/read', [], $this->bearer($user))->assertNoContent();

        $this->getJson('/api/v1/notifications', $this->bearer($user))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Cím 1');
        // Idempotens: másodszorra is 204.
        $this->postJson('/api/v1/notifications/'.urlencode($id).'/read', [], $this->bearer($user))->assertNoContent();
    }

    public function test_another_users_notification_cannot_be_marked_read(): void
    {
        $owner = $this->userWithNotifications(1);
        $other = User::factory()->create();
        $id = $this->getJson('/api/v1/notifications', $this->bearer($owner))->json('data.0.id');

        $this->postJson('/api/v1/notifications/'.urlencode($id).'/read', [], $this->bearer($other))->assertNoContent();

        $this->getJson('/api/v1/notifications', $this->bearer($owner))->assertJsonCount(1, 'data');
    }

    public function test_an_invalid_notification_id_does_not_match_the_route(): void
    {
        $user = $this->userWithNotifications(1);

        $this->postJson('/api/v1/notifications/valami/read', [], $this->bearer($user))->assertNotFound();
    }

    public function test_all_notifications_can_be_marked_read_at_once(): void
    {
        $user = $this->userWithNotifications(3);

        $this->postJson('/api/v1/notifications/read-all', [], $this->bearer($user))->assertNoContent();

        $this->getJson('/api/v1/notifications', $this->bearer($user))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/unread-counts', $this->bearer($user))->assertJsonPath('data.notifications', 0);
    }

    public function test_the_unread_counters_include_chat_and_notifications(): void
    {
        $user = $this->userWithNotifications(2);
        $partner = User::factory()->create();
        $this->usedUserIds[] = $partner->id;
        app(MatchesService::class)->createMatch($user->id, $partner->id);
        $this->postJson("/api/v1/chat/{$user->id}/messages", ['body' => 'Szia'], $this->bearer($partner))->assertCreated();

        $this->getJson('/api/v1/unread-counts', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.chat', 1)
            // 2 saját értesítés + az "új match" értesítés.
            ->assertJsonPath('data.notifications', 3);
    }

    public function test_the_unread_counters_stay_available_to_an_unverified_user_with_an_incomplete_profile(): void
    {
        $user = User::factory()->unverified()->create();
        $user->profile()->delete();
        $this->usedUserIds[] = $user->id;
        $this->app->forgetScopedInstances();

        $this->getJson('/api/v1/unread-counts', $this->bearer($user))->assertOk();
        $this->postJson('/api/v1/presence/heartbeat', [], $this->bearer($user))->assertNoContent();
    }

    public function test_a_suspended_user_is_locked_out_of_the_notifications_and_counters(): void
    {
        $user = $this->userWithNotifications(1);
        $user->forceFill(['suspended_at' => now()])->save();

        foreach (['/api/v1/notifications', '/api/v1/unread-counts'] as $path) {
            $this->getJson($path, $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'account_suspended');
        }
    }

    public function test_the_heartbeat_writes_the_shared_presence_key(): void
    {
        $user = User::factory()->create();
        $this->usedUserIds[] = $user->id;
        $redis = Redis::connection(config('presence.redis_connection'));
        $key = config('presence.key_prefix').'live:'.$user->id;
        $redis->del($key);

        $this->postJson('/api/v1/presence/heartbeat', [], $this->bearer($user))->assertNoContent();

        // Az app saját tagját írja, így a push-döntés külön látja a webes klienstől.
        $this->assertSame(['laravel-heartbeat-app'], $redis->zrange($key, 0, -1));
    }

    public function test_marking_notifications_read_requires_a_live_session(): void
    {
        $user = $this->userWithNotifications(1);
        $headers = $this->bearer($user);

        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();

        $this->postJson('/api/v1/notifications/read-all', [], $headers)->assertUnauthorized();
    }
}
