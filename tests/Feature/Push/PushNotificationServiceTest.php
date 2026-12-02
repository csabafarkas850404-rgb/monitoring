<?php

namespace Tests\Feature\Push;

use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Services\PushNotificationService;
use App\Services\UnreadCountsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * A PushNotificationService konstruktora opcionálisan fogad egy Messaging
 * implementációt (lásd app/Services/PushNotificationService.php) - itt egy
 * Mockery fake-et injektálunk, hogy a tényleges Firebase-küldés (és a
 * multicast válasz alapján történő elavult token takarítás) valódi Firebase
 * hívás nélkül tesztelhető legyen.
 */
class PushNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private array $createdTokens = [];

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        foreach ($this->createdTokens as $token) {
            DynamoFcmToken::find($token)?->delete();
        }

        Mockery::close();

        parent::tearDown();
    }

    private function uniqueToken(): string
    {
        $token = 'token-'.Str::uuid();
        $this->createdTokens[] = $token;

        return $token;
    }

    public function test_is_configured_reflects_the_firebase_credentials_config(): void
    {
        config(['services.firebase.credentials' => null]);
        $this->assertFalse((new PushNotificationService)->isConfigured());

        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $this->assertTrue((new PushNotificationService)->isConfigured());
    }

    public function test_it_does_not_call_firebase_when_not_configured(): void
    {
        config(['services.firebase.credentials' => null]);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldNotReceive('sendMulticast');

        $recipient = User::factory()->create();
        $sender = User::factory()->create();

        (new PushNotificationService($messaging))->sendNewMessageNotification($recipient, $sender, 'match-1');

        // A shouldNotReceive() önmagában is buktatná a tesztet (Mockery::close()
        // a tearDown-ban), de a "risky: no assertions" figyelmeztetés elkerülésére
        // legyen egy explicit assertion is.
        $this->assertTrue(true);
    }

    public function test_it_does_not_call_firebase_when_the_recipient_has_no_tokens(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldNotReceive('sendMulticast');

        $recipient = User::factory()->create();
        $sender = User::factory()->create();

        (new PushNotificationService($messaging))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertTrue(true);
    }

    public function test_it_sends_a_multicast_and_removes_stale_tokens_from_the_report(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);

        $recipient = User::factory()->create();
        $sender = User::factory()->create(['name' => 'Küldő Kata']);

        $validToken = $this->uniqueToken();
        $unknownToken = $this->uniqueToken();
        $invalidToken = $this->uniqueToken();

        DynamoFcmToken::register($recipient->id, $validToken);
        DynamoFcmToken::register($recipient->id, $unknownToken);
        DynamoFcmToken::register($recipient->id, $invalidToken);

        $report = MulticastSendReport::withItems([
            SendReport::success(MessageTarget::with(MessageTarget::TOKEN, $validToken), []),
            SendReport::failure(
                MessageTarget::with(MessageTarget::TOKEN, $unknownToken),
                NotFound::becauseTokenNotFound($unknownToken),
            ),
            SendReport::failure(
                MessageTarget::with(MessageTarget::TOKEN, $invalidToken),
                new InvalidArgument('The registration token is not a valid FCM registration token.'),
            ),
        ]);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->withArgs(function ($message, $tokens) use ($validToken, $unknownToken, $invalidToken) {
                $expected = [$invalidToken, $unknownToken, $validToken];
                sort($tokens);
                sort($expected);

                return $message instanceof CloudMessage && $tokens === $expected;
            })
            ->andReturn($report);

        (new PushNotificationService($messaging))->sendNewMessageNotification($recipient, $sender, 'match-42');

        $this->assertNotNull(DynamoFcmToken::find($validToken), 'A sikeresen kézbesített token nem törlődhet.');
        $this->assertNull(DynamoFcmToken::find($unknownToken), 'Az "unknown" (NotFound) tokent törölni kell.');
        $this->assertNull(DynamoFcmToken::find($invalidToken), 'Az érvénytelen tokent törölni kell.');
    }

    public function test_a_firebase_exception_is_reported_and_does_not_bubble_up(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);

        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $token = $this->uniqueToken();
        DynamoFcmToken::register($recipient->id, $token);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->once()->andThrow(new RuntimeException('Firebase is down'));

        // Nem szabad kivételt dobnia a hívónak (ChatPushController) felé.
        (new PushNotificationService($messaging))->sendNewMessageNotification($recipient, $sender, 'match-1');

        // A token a sikertelen kísérlet ellenére megmarad (nem "stale", csak a hívás bukott el).
        $this->assertNotNull(DynamoFcmToken::find($token));
    }

    public function test_messages_of_one_conversation_trigger_one_push_per_coalescing_window(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'chat.push_coalesce_seconds' => 60]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        DynamoFcmToken::register($recipient->id, $this->uniqueToken());

        $sentMulticasts = 0;
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->andReturnUsing(function () use (&$sentMulticasts) {
            $sentMulticasts++;

            return MulticastSendReport::withItems([]);
        });
        $service = new PushNotificationService($messaging);

        $service->sendNewMessageNotification($recipient, $sender, 'match-1');
        $service->sendNewMessageNotification($recipient, $sender, 'match-1');
        $service->sendNewMessageNotification($recipient, $sender, 'match-2');
        $this->travel(61)->seconds();
        $service->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertSame(3, $sentMulticasts);
    }

    public function test_the_platform_list_limits_the_tokens_the_push_goes_to(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => false]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        [$web, $ios, $android] = [$this->uniqueToken(), $this->uniqueToken(), $this->uniqueToken()];
        DynamoFcmToken::register($recipient->id, $web, 'web');
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        DynamoFcmToken::register($recipient->id, $android, 'android');
        $sent = [];
        $service = new PushNotificationService($this->recordingMessaging($sent));

        $service->sendNewMessageNotification($recipient, $sender, 'match-1', ['ios', 'android']);
        $service->sendGenericNotification($recipient, 'Cím', 'Szöveg', 'admin_message', '/notifications', 'nid-1', ['web']);

        // Platformonként külön multicast megy; a sorrendjük nem garantált.
        $tokens = array_merge(...array_map(fn (array $entry) => $entry['tokens'], $sent));
        $this->assertCount(3, $sent);
        $this->assertEqualsCanonicalizing([$ios, $android, $web], $tokens);
        $this->assertSame([$web], $sent[2]['tokens']);
    }

    /**
     * A beszélgetés-összevonás kliens-osztályonként külön ablakot tart: a
     * webre küldött push nem nyelheti el az appra küldöttet.
     */
    public function test_chat_push_coalescing_is_tracked_per_client_class(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'chat.push_coalesce_seconds' => 60, 'services.firebase.ios_badge' => false]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        [$web, $ios] = [$this->uniqueToken(), $this->uniqueToken()];
        DynamoFcmToken::register($recipient->id, $web, 'web');
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        $sent = [];
        $service = new PushNotificationService($this->recordingMessaging($sent));

        $service->sendNewMessageNotification($recipient, $sender, 'match-1', ['web']);
        $service->sendNewMessageNotification($recipient, $sender, 'match-1', ['ios', 'android']);
        $service->sendNewMessageNotification($recipient, $sender, 'match-1', ['web', 'ios', 'android']);

        $this->assertSame([[$web], [$ios]], array_map(fn (array $entry) => $entry['tokens'], $sent));
    }

    /**
     * Egy fake Messaging, ami minden multicast üzenetét (JSON-ná alakítva) és
     * célzott tokenjeit eltárolja.
     *
     * @param  list<array{message: array<string, mixed>, tokens: list<string>}>  $sent
     */
    private function recordingMessaging(array &$sent, ?MulticastSendReport $report = null): Messaging
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->andReturnUsing(function (CloudMessage $message, array $tokens) use (&$sent, $report) {
            $sent[] = ['message' => json_decode(json_encode($message), true), 'tokens' => $tokens];

            return $report ?? MulticastSendReport::withItems([]);
        });

        return $messaging;
    }

    /**
     * @param  list<array{message: array<string, mixed>, tokens: list<string>}>  $sent
     * @return array{message: array<string, mixed>, tokens: list<string>}
     */
    private function sentTo(array $sent, string $token): array
    {
        foreach ($sent as $entry) {
            if (in_array($token, $entry['tokens'], true)) {
                return $entry;
            }
        }

        $this->fail("A(z) {$token} tokenre nem ment üzenet.");
    }

    public function test_each_platform_gets_its_own_message_with_platform_specific_config(): void
    {
        config([
            'services.firebase.credentials' => '/path/to/fake-credentials.json',
            'services.firebase.ios_badge' => false,
            'services.firebase.android_channels' => ['chat' => 'chat_channel', 'default' => 'general_channel'],
        ]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        [$web, $ios, $android] = [$this->uniqueToken(), $this->uniqueToken(), $this->uniqueToken()];
        DynamoFcmToken::register($recipient->id, $web, 'web');
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        DynamoFcmToken::register($recipient->id, $android, 'android');
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent)))->sendNewMessageNotification($recipient, $sender, 'match-77');

        $this->assertCount(3, $sent);

        $webMessage = $this->sentTo($sent, $web)['message'];
        $this->assertSame(['type' => 'new_message', 'match_id' => 'match-77', 'sender_id' => (string) $sender->id, 'url' => '/chat'], $webMessage['data']);
        $this->assertSame('high', $webMessage['webpush']['headers']['Urgency']);
        $this->assertArrayNotHasKey('android', $webMessage);
        $this->assertArrayNotHasKey('apns', $webMessage);

        $iosMessage = $this->sentTo($sent, $ios)['message'];
        $this->assertSame(['type' => 'new_message', 'match_id' => 'match-77', 'sender_id' => (string) $sender->id], $iosMessage['data']);
        $this->assertSame('10', $iosMessage['apns']['headers']['apns-priority']);
        $this->assertSame('match-77', $iosMessage['apns']['headers']['apns-collapse-id']);
        $this->assertSame('match-77', $iosMessage['apns']['payload']['aps']['thread-id']);
        $this->assertSame('default', $iosMessage['apns']['payload']['aps']['sound']);
        $this->assertArrayNotHasKey('badge', $iosMessage['apns']['payload']['aps']);
        $this->assertArrayNotHasKey('webpush', $iosMessage);

        $androidMessage = $this->sentTo($sent, $android)['message'];
        $this->assertSame(['type' => 'new_message', 'match_id' => 'match-77', 'sender_id' => (string) $sender->id], $androidMessage['data']);
        $this->assertSame('high', $androidMessage['android']['priority']);
        $this->assertSame('match-77', $androidMessage['android']['collapse_key']);
        $this->assertSame('chat_channel', $androidMessage['android']['notification']['channel_id']);
        $this->assertSame('match-77', $androidMessage['android']['notification']['tag']);
        $this->assertArrayNotHasKey('webpush', $androidMessage);
    }

    public function test_tokens_without_a_platform_are_treated_as_web_tokens(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();
        $legacy = $this->uniqueToken();
        (new DynamoFcmToken(['token' => $legacy, 'user_id' => $recipient->id]))->save();
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent)))->sendGenericNotification($recipient, 'Cím', 'Szöveg', 'admin_message', '/notifications', 'nid-1');

        $this->assertCount(1, $sent);
        $this->assertSame('high', $sent[0]['message']['webpush']['headers']['Urgency']);
        $this->assertSame('/notifications', $sent[0]['message']['data']['url']);
    }

    public function test_a_generic_notification_carries_its_type_and_id_and_only_web_gets_the_url(): void
    {
        config([
            'services.firebase.credentials' => '/path/to/fake-credentials.json',
            'services.firebase.ios_badge' => false,
            'services.firebase.android_channels' => ['chat' => 'chat_channel', 'default' => 'general_channel'],
        ]);
        $recipient = User::factory()->create();
        [$web, $ios, $android] = [$this->uniqueToken(), $this->uniqueToken(), $this->uniqueToken()];
        DynamoFcmToken::register($recipient->id, $web, 'web');
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        DynamoFcmToken::register($recipient->id, $android, 'android');
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent)))
            ->sendGenericNotification($recipient, 'Új match', 'Szöveg', 'new_match', '/matches', '0001#abc');

        $this->assertSame(['type' => 'new_match', 'notification_id' => '0001#abc', 'url' => '/matches'], $this->sentTo($sent, $web)['message']['data']);

        $iosMessage = $this->sentTo($sent, $ios)['message'];
        $this->assertSame(['type' => 'new_match', 'notification_id' => '0001#abc'], $iosMessage['data']);
        $this->assertSame('new_match', $iosMessage['apns']['payload']['aps']['thread-id']);
        $this->assertArrayNotHasKey('apns-collapse-id', $iosMessage['apns']['headers']);

        $androidMessage = $this->sentTo($sent, $android)['message'];
        $this->assertSame(['type' => 'new_match', 'notification_id' => '0001#abc'], $androidMessage['data']);
        $this->assertSame('normal', $androidMessage['android']['priority']);
        $this->assertSame('general_channel', $androidMessage['android']['notification']['channel_id']);
        $this->assertArrayNotHasKey('collapse_key', $androidMessage['android']);
    }

    public function test_the_ios_badge_is_the_sum_of_unread_messages_and_notifications(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => true]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $ios = $this->uniqueToken();
        $android = $this->uniqueToken();
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        DynamoFcmToken::register($recipient->id, $android, 'android');
        $unread = Mockery::mock(UnreadCountsService::class);
        $unread->shouldReceive('forUser')->with($recipient->id)->once()->andReturn(['chat' => 3, 'notifications' => 2]);
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent), $unread))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertSame(5, $this->sentTo($sent, $ios)['message']['apns']['payload']['aps']['badge']);
        $this->assertStringNotContainsString('badge', json_encode($this->sentTo($sent, $android)['message']));
    }

    public function test_the_unread_counts_are_not_read_for_a_user_without_ios_tokens(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => true]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        DynamoFcmToken::register($recipient->id, $this->uniqueToken(), 'android');
        DynamoFcmToken::register($recipient->id, $this->uniqueToken(), 'web');
        $unread = Mockery::mock(UnreadCountsService::class);
        $unread->shouldNotReceive('forUser');
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent), $unread))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertCount(2, $sent);
    }

    public function test_the_push_is_sent_without_a_badge_when_the_unread_counts_fail(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => true]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $ios = $this->uniqueToken();
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        $unread = Mockery::mock(UnreadCountsService::class);
        $unread->shouldReceive('forUser')->andThrow(new RuntimeException('redis down'));
        Exceptions::fake();
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent), $unread))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertArrayNotHasKey('badge', $this->sentTo($sent, $ios)['message']['apns']['payload']['aps']);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_ios_badge_is_not_computed_when_it_is_switched_off(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => false]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        DynamoFcmToken::register($recipient->id, $this->uniqueToken(), 'ios');
        $unread = Mockery::mock(UnreadCountsService::class);
        $unread->shouldNotReceive('forUser');
        $sent = [];

        (new PushNotificationService($this->recordingMessaging($sent), $unread))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertCount(1, $sent);
    }

    public function test_the_real_unread_counts_end_up_in_the_ios_badge(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => true]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $ios = $this->uniqueToken();
        DynamoFcmToken::register($recipient->id, $ios, 'ios');
        Redis::set("chat:unread_count:{$recipient->id}", 4);
        Redis::set("notifications:unread_count:{$recipient->id}", 1);
        $sent = [];

        try {
            (new PushNotificationService($this->recordingMessaging($sent)))->sendNewMessageNotification($recipient, $sender, 'match-1');
        } finally {
            Redis::del("chat:unread_count:{$recipient->id}", "notifications:unread_count:{$recipient->id}");
        }

        $this->assertSame(5, $this->sentTo($sent, $ios)['message']['apns']['payload']['aps']['badge']);
    }

    public function test_stale_tokens_are_removed_per_platform_and_one_failing_platform_does_not_block_the_others(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json', 'services.firebase.ios_badge' => false]);
        $recipient = User::factory()->create();
        $sender = User::factory()->create();
        $staleIos = $this->uniqueToken();
        $android = $this->uniqueToken();
        DynamoFcmToken::register($recipient->id, $staleIos, 'ios');
        DynamoFcmToken::register($recipient->id, $android, 'android');

        $staleReport = MulticastSendReport::withItems([
            SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, $staleIos), NotFound::becauseTokenNotFound($staleIos)),
        ]);
        $calls = 0;
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')->andReturnUsing(function (CloudMessage $message, array $tokens) use (&$calls, $staleReport, $staleIos) {
            $calls++;

            return $tokens === [$staleIos] ? $staleReport : throw new RuntimeException('android down');
        });
        Exceptions::fake();

        (new PushNotificationService($messaging))->sendNewMessageNotification($recipient, $sender, 'match-1');

        $this->assertSame(2, $calls);
        $this->assertNull(DynamoFcmToken::find($staleIos));
        $this->assertNotNull(DynamoFcmToken::find($android));
        Exceptions::assertReported(RuntimeException::class);
    }
}
