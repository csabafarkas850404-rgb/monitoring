<?php

namespace Tests\Feature\Push;

use App\Jobs\SendChatPushJob;
use App\Jobs\SendNotificationPushJob;
use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Mockery;
use Tests\TestCase;

/**
 * A booker-node push-fallback végpontjai (Internal\ChatPushController,
 * Internal\NotificationPushController) csak sorba állítanak - a tényleges
 * FCM-küldést ezek a jobok végzik az "external" queue-n.
 */
class SendPushJobsTest extends TestCase
{
    use RefreshDatabase;

    private array $createdTokens = [];

    private int $sentMulticasts = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdTokens as $token) {
            DynamoFcmToken::find($token)?->delete();
        }

        Mockery::close();

        parent::tearDown();
    }

    public function test_the_chat_push_job_sends_to_the_recipients_devices(): void
    {
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $this->registerToken($recipient);

        (new SendChatPushJob($sender->id, $recipient->id, 'match-1'))->handle(new PushNotificationService($this->countingMessaging()));

        $this->assertSame(1, $this->sentMulticasts);
    }

    public function test_the_chat_push_job_is_a_no_op_when_the_recipient_no_longer_exists(): void
    {
        $sender = User::factory()->create();

        (new SendChatPushJob($sender->id, 999999, 'match-1'))->handle(new PushNotificationService($this->countingMessaging()));

        $this->assertSame(0, $this->sentMulticasts);
    }

    public function test_the_notification_push_job_sends_to_the_recipients_devices(): void
    {
        $recipient = User::factory()->create();
        $this->registerToken($recipient);

        (new SendNotificationPushJob($recipient->id, 'Cím', 'Szöveg', 'admin_message', '/notifications'))
            ->handle(new PushNotificationService($this->countingMessaging()));

        $this->assertSame(1, $this->sentMulticasts);
    }

    private function countingMessaging(): Messaging
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->andReturnUsing(function () {
            $this->sentMulticasts++;

            return MulticastSendReport::withItems([]);
        });

        return $messaging;
    }

    private function registerToken(User $user): void
    {
        $token = 'token-'.Str::uuid();
        $this->createdTokens[] = $token;
        DynamoFcmToken::register($user->id, $token);
    }
}
