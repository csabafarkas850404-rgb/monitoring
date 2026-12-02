<?php

namespace Tests\Feature\Internal;

use App\Jobs\SendNotificationPushJob;
use App\Models\User;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationPushControllerTest extends TestCase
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

        return $this->postJson('/api/internal/notifications/push-fallback', $payload, $headers);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'recipient_id' => 1,
            'type' => 'admin_message',
            'title' => 'Cím',
            'body' => 'Szöveg',
        ], $overrides);
    }

    public function test_a_request_without_the_secret_header_is_rejected(): void
    {
        $response = $this->postFallback($this->payload(), secret: null);

        $response->assertStatus(403);
    }

    public function test_a_request_with_the_wrong_secret_is_rejected(): void
    {
        $response = $this->postFallback($this->payload(), secret: 'wrong-secret');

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
        $recipient = User::factory()->create();

        $response = $this->postFallback($this->payload(['recipient_id' => $recipient->id]));

        $response->assertOk();
        $response->assertJson(['ok' => true, 'sent' => false, 'reason' => 'push_not_configured']);
    }

    public function test_it_reports_user_not_found_for_an_unknown_recipient(): void
    {
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);

        $response = $this->postFallback($this->payload(['recipient_id' => 999999]));

        $response->assertOk();
        $response->assertJson(['ok' => true, 'sent' => false, 'reason' => 'user_not_found']);
    }

    public function test_it_queues_the_push_on_the_external_queue_for_a_known_recipient(): void
    {
        Queue::fake();
        config(['services.firebase.credentials' => '/path/to/fake-credentials.json']);
        $recipient = User::factory()->create();

        $response = $this->postFallback($this->payload(['recipient_id' => $recipient->id]));

        $response->assertOk();
        $response->assertJson(['ok' => true, 'queued' => true]);
        Queue::assertPushedOn(Queues::EXTERNAL, SendNotificationPushJob::class, fn (SendNotificationPushJob $job) => $job->recipientId === $recipient->id);
    }
}
