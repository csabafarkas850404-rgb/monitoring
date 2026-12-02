<?php

namespace Tests\Feature;

use App\Jobs\DeleteUserDynamoDataJob;
use App\Models\DynamoFcmToken;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A GDPR "elfeledtetéshez való jog" (17. cikk): a törölt fiók DynamoDB-ben
 * tárolt személyes adatai (értesítések, push-tokenek) - lásd App\Jobs\
 * DeleteUserDynamoDataJob docblockja.
 */
class DeleteUserDynamoDataJobTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        parent::tearDown();
    }

    public function test_it_deletes_the_notifications_of_the_user_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = app(UserNotificationService::class);
        $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Az övé', 'x');
        $service->sendToUser($other, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Másé', 'x');

        (new DeleteUserDynamoDataJob($user->id))->handle();

        $this->assertCount(0, $service->getForUser($user->id));
        $this->assertCount(1, $service->getForUser($other->id));
    }

    public function test_it_deletes_the_push_tokens_of_the_user(): void
    {
        $user = User::factory()->create();
        DynamoFcmToken::register($user->id, 'token-delete-job-1', 'web');

        (new DeleteUserDynamoDataJob($user->id))->handle();

        $this->assertNull(DynamoFcmToken::find('token-delete-job-1'));
    }
}
