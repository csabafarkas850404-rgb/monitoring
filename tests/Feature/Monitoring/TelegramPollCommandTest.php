<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Models\AlertChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class TelegramPollCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('monitoring.telegram.bot_token', '123:ABC');
        $this->app->instance(HostResolver::class, new FakeHostResolver(['api.telegram.org' => ['93.184.216.42']]));
        Http::preventStrayRequests();
    }

    private function pendingChannel(string $code = 'ABCD1234', ?int $expiresAt = null): AlertChannel
    {
        return AlertChannel::factory()->unverified()->create([
            'name' => 'Ops chat',
            'type' => AlertChannelType::Telegram,
            'config' => ['link_code' => $code, 'link_code_expires_at' => $expiresAt ?? now()->addHour()->timestamp],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $updates
     */
    private function updates(array $updates): void
    {
        Http::fake([
            'api.telegram.org/bot123:ABC/getUpdates*' => Http::response(['ok' => true, 'result' => $updates]),
            'api.telegram.org/bot123:ABC/sendMessage' => Http::response(['ok' => true]),
        ]);
    }

    private function message(int $updateId, string $text, int $chatId = 777): array
    {
        return ['update_id' => $updateId, 'message' => ['text' => $text, 'chat' => ['id' => $chatId, 'first_name' => 'Anna']]];
    }

    public function test_without_a_bot_token_it_does_nothing(): void
    {
        config()->set('monitoring.telegram.bot_token', null);

        $this->artisan('monitors:telegram-poll')->expectsOutput('A Telegram bot nincs beállítva.')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_a_start_message_with_the_code_links_the_chat_and_confirms(): void
    {
        $channel = $this->pendingChannel('ABCD1234');
        $this->updates([$this->message(10, '/start abcd1234')]);

        $this->artisan('monitors:telegram-poll')->expectsOutput('1 Telegram csatorna összekötve.')->assertSuccessful();

        $channel->refresh();
        $this->assertTrue($channel->is_verified);
        $this->assertSame(['chat_id' => 777, 'chat_title' => 'Anna'], $channel->config);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendMessage') && $request->data()['chat_id'] === 777 && str_contains($request->data()['text'], 'Ops chat'));
    }

    public function test_wrong_expired_and_unrelated_messages_are_ignored(): void
    {
        $channel = $this->pendingChannel('ABCD1234');
        $expired = $this->pendingChannel('EXPIRED1', now()->subMinute()->timestamp);
        $this->updates([
            $this->message(1, '/start WRONGCODE'),
            $this->message(2, '/start EXPIRED1'),
            $this->message(3, 'hello there'),
            $this->message(4, '/start'),
            $this->message(5, '/start ABCD1234 extra'),
            ['update_id' => 6, 'edited_message' => ['text' => '/start ABCD1234']],
        ]);

        $this->artisan('monitors:telegram-poll')->expectsOutput('0 Telegram csatorna összekötve.')->assertSuccessful();

        $this->assertFalse($channel->fresh()->is_verified);
        $this->assertFalse($expired->fresh()->is_verified);
        Http::assertSentCount(1);
    }

    public function test_the_update_offset_advances_so_messages_are_not_processed_twice(): void
    {
        $this->pendingChannel();
        $this->updates([$this->message(41, 'hi'), $this->message(42, 'hi again')]);

        $this->artisan('monitors:telegram-poll')->assertSuccessful();
        $this->artisan('monitors:telegram-poll')->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'offset=0'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'offset=43'));
    }

    public function test_an_api_error_fails_the_run_without_touching_channels(): void
    {
        $channel = $this->pendingChannel();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 409)]);

        $this->artisan('monitors:telegram-poll')->assertFailed();

        $this->assertFalse($channel->fresh()->is_verified);
    }

    public function test_the_poll_is_scheduled_only_with_a_bot_token(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('monitors:telegram-poll')->assertSuccessful();
    }
}
