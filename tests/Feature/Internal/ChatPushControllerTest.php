<?php

namespace Tests\Feature\Internal;

use App\Jobs\SendChatPushJob;
use App\Models\User;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ChatPushControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.internal.secret' => 'test-internal-secret']);
    }

    private function postFallback(array $payload, ?string $secret = 'test-internal-secret')
    {
        $headers = $secret !== null ? ['X-Internal-Secret' => $secret] : [];

        return $this->postJson('/api/internal/chat/push-fallback', $payload, $headers);
    }

    public function test_a_request_without_the_secret_header_is_rejected(): void
    {
        $response = $this->postFallback(['sender_id' => 1, 'recipient_id' => 2, 'match_id' => 'm1'], secret: null);

        $response->assertStatus(403);
    }

    public function test_a_request_with_the_wrong_secret_is_rejected(): void
    {
        $response = $this->postFallback(['sender_id' => 1, 'recipient_id' => 2, 'match_id' => 'm1'], secret: 'wrong-secret');

        $response->assertStatus(403);
    }

    public function test_it_validates_the_required_fields(): void
    {
        $response = $this->postFallback([]);

        $response->assertStatus(422);
    }

    public function test_it_reports_push_not_configured_when_firebase_credentials_are_missing(): void
    {
        config(['services.firebase.credentials' => null]);
        [$sender, $recipient] = [User::factory()->create(), User::factory()->create()];

        $response = $this->postFallback([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'match_id' => 'm1',
        ]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'sent' => false, 'reason' => 'push_not_configured']);
    }

    public function test_it_reports_user_not_found_for_an_unknown_recipient(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $sender = User::factory()->create();

        $response = $this->postFallback([
            'sender_id' => $sender->id,
            'recipient_id' => 999999,
            'match_id' => 'm1',
        ]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'sent' => false, 'reason' => 'user_not_found']);
    }

    public function test_it_queues_the_push_on_the_external_queue_for_a_valid_pair(): void
    {
        Queue::fake();
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        [$sender, $recipient] = [User::factory()->create(), User::factory()->create()];

        $response = $this->postFallback([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'match_id' => 'm1',
        ]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'queued' => true]);
        Queue::assertPushedOn(Queues::EXTERNAL, SendChatPushJob::class, fn (SendChatPushJob $job) => $job->senderId === $sender->id
            && $job->recipientId === $recipient->id
            && $job->matchId === 'm1');
    }
}
