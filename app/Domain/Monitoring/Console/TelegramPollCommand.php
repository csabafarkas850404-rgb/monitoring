<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Delivery\AlertMessage;
use App\Domain\Monitoring\Delivery\ChannelDispatcher;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Exceptions\ChannelDeliveryException;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * Percenként fut (ha van Telegram bot token): lekéri a bot új üzeneteit (getUpdates), és ha
 * valaki "/start <kód>" üzenetet küldött egy függő Telegram csatorna összekötő kódjával,
 * a csatorna chat_id-jét beállítja, megerősítettnek jelöli, és visszaigazolást küld. A
 * lekérés offsetét a cache őrzi. (A bot webhook-ja nem lehet beállítva: a Telegram ilyenkor
 * a getUpdates-t nem engedi.)
 */
class TelegramPollCommand extends Command
{
    private const string OFFSET_KEY = 'monitoring:telegram:update-offset';

    protected $signature = 'monitors:telegram-poll';

    protected $description = 'Összeköti a függő Telegram csatornákat a bothoz küldött /start <kód> üzenetek alapján.';

    public function handle(SafeHttpClient $client, ChannelDispatcher $dispatcher): int
    {
        $token = (string) config('monitoring.telegram.bot_token');

        if ($token === '') {
            $this->info('A Telegram bot nincs beállítva.');

            return self::SUCCESS;
        }

        try {
            $response = $client->send('GET', "https://api.telegram.org/bot{$token}/getUpdates?timeout=0&allowed_updates=%5B%22message%22%5D&offset=".(int) Cache::get(self::OFFSET_KEY, 0), 10)->response;
        } catch (UnsafeTargetException|ConnectionException $exception) {
            $this->warn('A Telegram nem érhető el: '.$exception->getMessage());

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->warn('A Telegram hibát adott: HTTP '.$response->status());

            return self::FAILURE;
        }

        $linked = 0;
        $offset = null;

        foreach ((array) $response->json('result', []) as $update) {
            $offset = max((int) $offset, (int) ($update['update_id'] ?? 0) + 1);

            $text = trim((string) ($update['message']['text'] ?? ''));
            $chatId = $update['message']['chat']['id'] ?? null;

            if ($chatId === null || ! preg_match('/^\/start\s+([A-Za-z0-9]{8})$/', $text, $matches)) {
                continue;
            }

            $channel = $this->pendingChannelFor(strtoupper($matches[1]));

            if ($channel === null) {
                continue;
            }

            $chat = $update['message']['chat'];
            $channel->forceFill([
                'config' => ['chat_id' => $chatId, 'chat_title' => (string) ($chat['title'] ?? $chat['first_name'] ?? $chat['username'] ?? 'Telegram')],
                'is_verified' => true,
            ])->save();
            $linked++;

            $this->sendLinkedReply($dispatcher, $channel);
        }

        if ($offset !== null) {
            Cache::forever(self::OFFSET_KEY, $offset);
        }

        $this->info("{$linked} Telegram csatorna összekötve.");

        return self::SUCCESS;
    }

    private function pendingChannelFor(string $code): ?AlertChannel
    {
        return AlertChannel::query()
            ->where('type', AlertChannelType::Telegram->value)
            ->where('is_verified', false)
            ->get()
            ->first(fn (AlertChannel $channel): bool => isset($channel->config['link_code'])
                && hash_equals((string) $channel->config['link_code'], $code)
                && (int) ($channel->config['link_code_expires_at'] ?? 0) >= now()->timestamp);
    }

    private function sendLinkedReply(ChannelDispatcher $dispatcher, AlertChannel $channel): void
    {
        $locale = $channel->user?->preferredLocale() ?? config('app.locale');

        try {
            $dispatcher->send($channel, new AlertMessage(
                'linked',
                __('monitoring.channels.telegram.linked_title', [], $locale),
                __('monitoring.channels.telegram.linked_reply', ['channel' => $channel->name], $locale),
                route('monitors.index'),
            ));
        } catch (ChannelDeliveryException $exception) {
            report($exception);
        }
    }
}
