<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Delivery\AlertMessage;
use App\Domain\Monitoring\Delivery\ChannelDispatcher;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Exceptions\ChannelDeliveryException;
use App\Domain\Monitoring\Jobs\SendChannelAlertJob;
use App\Domain\Monitoring\Models\AlertChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class ChannelDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function message(): AlertMessage
    {
        return new AlertMessage('down', 'Webshop is down', 'Webshop (https://shop.example.com/) is not reachable.', 'https://monitoring.test/monitors/7', 7, 'Webshop', 'https://shop.example.com/', 'down');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'hooks.slack.com' => ['93.184.216.40'],
            'discord.com' => ['93.184.216.41'],
            'api.telegram.org' => ['93.184.216.42'],
            'hooks.example.com' => ['93.184.216.43'],
            'internal.example.com' => ['10.0.0.5'],
        ]));
        Http::preventStrayRequests();
        config()->set('monitoring.telegram.bot_token', '123:ABC');
    }

    private function dispatch(AlertChannel $channel): void
    {
        app(ChannelDispatcher::class)->send($channel, $this->message());
    }

    public function test_slack_receives_a_text_message(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/xyz']]);

        $this->dispatch($channel);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://hooks.slack.com/services/T0/B0/xyz'
                && $request->data() === ['text' => "Webshop is down\nWebshop (https://shop.example.com/) is not reachable.\nhttps://monitoring.test/monitors/7"]
                && str_contains($request->header('Content-Type')[0], 'application/json');
        });
    }

    public function test_discord_receives_content_capped_below_its_limit(): void
    {
        Http::fake(['discord.com/*' => Http::response('', 204)]);
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Discord, 'config' => ['webhook_url' => 'https://discord.com/api/webhooks/123/abc-DEF']]);

        app(ChannelDispatcher::class)->send($channel, new AlertMessage('down', str_repeat('A', 3000), 'b', 'https://x'));

        Http::assertSent(fn (Request $request): bool => mb_strlen($request->data()['content']) === 1900);
    }

    public function test_a_webhook_gets_json_with_a_valid_hmac_signature(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Webhook, 'config' => ['webhook_url' => 'https://hooks.example.com/monitoring', 'secret' => 'top-secret']]);

        $this->dispatch($channel);

        Http::assertSent(function (Request $request): bool {
            $body = $request->body();
            $payload = json_decode($body, true);

            return $request->header('X-Monitoring-Event')[0] === 'monitor.down'
                && $request->header('X-Monitoring-Signature')[0] === 'sha256='.hash_hmac('sha256', $body, 'top-secret')
                && $payload['event'] === 'monitor.down'
                && $payload['title'] === 'Webshop is down'
                && $payload['monitor'] === ['id' => 7, 'name' => 'Webshop', 'target' => 'https://shop.example.com/', 'status' => 'down']
                && isset($payload['sent_at']);
        });
    }

    public function test_event_names_are_stable_identifiers(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('')]);
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Webhook, 'config' => ['webhook_url' => 'https://hooks.example.com/x', 'secret' => 's']]);
        $events = [];

        foreach (['down', 'recovered', 'ssl', 'domain', 'test'] as $event) {
            app(ChannelDispatcher::class)->send($channel, new AlertMessage($event, 't', 'b', 'https://x'));
        }
        Http::assertSent(function (Request $request) use (&$events): bool {
            $events[] = $request->header('X-Monitoring-Event')[0];

            return true;
        });

        $this->assertSame(['monitor.down', 'monitor.recovered', 'ssl.expiring', 'domain.expiring', 'test'], $events);
    }

    public function test_telegram_sends_a_message_to_the_linked_chat(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Telegram, 'config' => ['chat_id' => 555]]);

        $this->dispatch($channel);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot123:ABC/sendMessage'
            && $request->data()['chat_id'] === 555
            && str_starts_with($request->data()['text'], 'Webshop is down'));
    }

    public function test_a_telegram_channel_without_a_chat_or_token_is_not_ready(): void
    {
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Telegram, 'config' => ['link_code' => 'ABCDEFGH']]);

        try {
            $this->dispatch($channel);
            $this->fail('Expected a delivery failure.');
        } catch (ChannelDeliveryException $exception) {
            $this->assertSame('telegram_not_ready', $exception->reason);
        }

        Http::assertNothingSent();
    }

    public function test_failures_are_reported_with_a_stable_reason(): void
    {
        $channel = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/xyz']]);

        Http::fake(['hooks.slack.com/*' => Http::response('no', 500)]);
        $this->assertReason('http_500', $channel);

        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));
        $this->assertReason('connection_failed', $channel);

        $private = AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Webhook, 'config' => ['webhook_url' => 'https://internal.example.com/hook']]);
        $this->assertReason('unsafe_target', $private);

        $this->assertReason('missing_target', AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Webhook, 'config' => []]));
        $this->assertReason('unsupported_channel', AlertChannel::factory()->unowned()->make(['type' => AlertChannelType::Sms, 'config' => []]));
    }

    private function assertReason(string $reason, AlertChannel $channel): void
    {
        try {
            $this->dispatch($channel);
            $this->fail("Expected failure {$reason}.");
        } catch (ChannelDeliveryException $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    public function test_the_job_delivers_through_the_dispatcher_and_skips_missing_or_unverified_channels(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $verified = AlertChannel::factory()->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/xyz']]);
        $pending = AlertChannel::factory()->unverified()->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/abc']]);

        (new SendChannelAlertJob($verified->id, $this->message()->toArray()))->handle(app(ChannelDispatcher::class));
        (new SendChannelAlertJob($pending->id, $this->message()->toArray()))->handle(app(ChannelDispatcher::class));
        (new SendChannelAlertJob(999999, $this->message()->toArray()))->handle(app(ChannelDispatcher::class));

        Http::assertSentCount(1);
    }

    public function test_the_job_retries_on_the_external_queue(): void
    {
        $job = new SendChannelAlertJob(1, $this->message()->toArray());

        $this->assertSame('external', $job->queue);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120], $job->backoff());
    }

    public function test_a_failed_delivery_surfaces_so_the_queue_can_retry(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('no', 502)]);
        $channel = AlertChannel::factory()->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => 'https://hooks.slack.com/services/T0/B0/xyz']]);

        $this->expectException(ChannelDeliveryException::class);

        (new SendChannelAlertJob($channel->id, $this->message()->toArray()))->handle(app(ChannelDispatcher::class));
    }

    public function test_the_message_survives_the_queue_round_trip(): void
    {
        $message = $this->message();

        $this->assertEquals($message, AlertMessage::fromArray($message->toArray()));
    }
}
