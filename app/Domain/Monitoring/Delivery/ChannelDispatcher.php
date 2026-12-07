<?php

namespace App\Domain\Monitoring\Delivery;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Exceptions\ChannelDeliveryException;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Illuminate\Http\Client\ConnectionException;

/**
 * A riasztás kézbesítése egy nem e-mail csatornára: Slack és Discord (bejövő
 * webhook), általános webhook (JSON, HMAC-SHA256 aláírással) és Telegram
 * (sendMessage). Minden kimenő kérés a SafeHttpClienten megy, így a
 * felhasználó által megadott URL-ek sem érhetnek el belső címet.
 */
class ChannelDispatcher
{
    public function __construct(private readonly SafeHttpClient $client) {}

    /**
     * @throws ChannelDeliveryException
     */
    public function send(AlertChannel $channel, AlertMessage $message): void
    {
        $config = $channel->config;
        $timeout = (int) config('monitoring.channel_delivery_timeout_seconds');

        [$url, $body, $headers] = match ($channel->type) {
            AlertChannelType::Slack => [(string) ($config['webhook_url'] ?? ''), $this->json(['text' => $message->text()]), []],
            AlertChannelType::Discord => [(string) ($config['webhook_url'] ?? ''), $this->json(['content' => mb_substr($message->text(), 0, 1900)]), []],
            AlertChannelType::Webhook => $this->webhookRequest($config, $message),
            AlertChannelType::Telegram => $this->telegramRequest($config, $message),
            default => throw new ChannelDeliveryException('unsupported_channel', $channel->type->value),
        };

        if ($url === '') {
            throw new ChannelDeliveryException('missing_target');
        }

        try {
            $response = $this->client->send('POST', $url, $timeout, ['Content-Type' => 'application/json', ...$headers], $body)->response;
        } catch (UnsafeTargetException $exception) {
            throw new ChannelDeliveryException('unsafe_target', $exception->reason);
        } catch (ConnectionException $exception) {
            throw new ChannelDeliveryException('connection_failed', mb_substr($exception->getMessage(), 0, 120));
        }

        if (! $response->successful()) {
            throw new ChannelDeliveryException('http_'.$response->status());
        }
    }

    /**
     * Telegram: a Bot API sendMessage hívása a csatorna chat_id-jére.
     *
     * @param  array<string, mixed>  $config
     * @return array{string, string, array<string, string>}
     */
    private function telegramRequest(array $config, AlertMessage $message): array
    {
        $token = (string) config('monitoring.telegram.bot_token');
        $chatId = $config['chat_id'] ?? null;

        if ($token === '' || $chatId === null) {
            throw new ChannelDeliveryException('telegram_not_ready');
        }

        return ["https://api.telegram.org/bot{$token}/sendMessage", $this->json(['chat_id' => $chatId, 'text' => $message->text(), 'disable_web_page_preview' => true]), []];
    }

    /**
     * Általános webhook: JSON a riasztás adataival, HMAC-SHA256 aláírással a törzsön
     * (X-Monitoring-Signature: sha256=...), hogy a fogadó ellenőrizhesse a feladót.
     *
     * @param  array<string, mixed>  $config
     * @return array{string, string, array<string, string>}
     */
    private function webhookRequest(array $config, AlertMessage $message): array
    {
        $body = $this->json([
            'event' => $this->eventName($message->event),
            'title' => $message->title,
            'message' => $message->body,
            'url' => $message->url,
            'monitor' => $message->monitorId === null ? null : [
                'id' => $message->monitorId,
                'name' => $message->monitorName,
                'target' => $message->monitorTarget,
                'status' => $message->monitorStatus,
            ],
            'sent_at' => now()->toIso8601String(),
        ]);

        $headers = ['X-Monitoring-Event' => $this->eventName($message->event)];

        if (($config['secret'] ?? '') !== '') {
            $headers['X-Monitoring-Signature'] = 'sha256='.hash_hmac('sha256', $body, (string) $config['secret']);
        }

        return [(string) ($config['webhook_url'] ?? ''), $body, $headers];
    }

    private function eventName(string $event): string
    {
        return match ($event) {
            'down' => 'monitor.down',
            'recovered' => 'monitor.recovered',
            'ssl' => 'ssl.expiring',
            'domain' => 'domain.expiring',
            default => $event,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
