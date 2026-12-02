<?php

namespace Tests\Feature;

use App\Jobs\BroadcastNotificationJob;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BroadcastNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Több teszt (pl. a matchet létrehozók) értesítést hagy a közös
        // DynamoDB _test táblában, a user id-k pedig tesztenként
        // újrakezdődnek - egy ottmaradt értesítés elrontaná a "pontosan egy
        // értesítés" állítást.
        $this->deleteAllNotifications();
    }

    protected function tearDown(): void
    {
        $this->deleteAllNotifications();

        parent::tearDown();
    }

    private function deleteAllNotifications(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $n) => $n->delete());
    }

    public function test_it_sends_the_notification_to_every_user(): void
    {
        $users = User::factory()->count(3)->create();

        (new BroadcastNotificationJob(UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/chat', null))
            ->handle(app(UserNotificationService::class));

        foreach ($users as $user) {
            $list = app(UserNotificationService::class)->getForUser($user->id);
            $this->assertCount(1, $list, "User #{$user->id} nem kapott értesítést.");
            $this->assertSame('Cím', $list->first()->title);
        }
    }

    public function test_it_drops_the_cached_unread_count_of_every_recipient(): void
    {
        $users = User::factory()->count(2)->create();
        $service = app(UserNotificationService::class);
        $users->each(fn (User $user) => $service->getUnreadCount($user->id));

        (new BroadcastNotificationJob(UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', null, null))
            ->handle($service);

        foreach ($users as $user) {
            $this->assertSame(1, $service->getUnreadCount($user->id), "User #{$user->id} számlálója nem frissült.");
        }
    }
}
