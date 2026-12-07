<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorCheckRunner;
use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class AlertChannelTypesTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private const string SLACK = 'https://hooks.slack.com/services/T0/B0/secretpart1234';

    private const string DISCORD = 'https://discord.com/api/webhooks/123456/secret-token_abcd';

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
    }

    public function test_telegram_is_offered_only_when_a_bot_is_configured(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);

        $this->actingAs($user)->get(route('alert-channels.index'))->assertOk()->assertDontSee('value="telegram"', false)->assertSee('value="slack"', false)->assertSee('value="webhook"', false);

        config()->set('monitoring.telegram.bot_token', '123:ABC');
        $this->actingAs($user)->get(route('alert-channels.index'))->assertSee('value="telegram"', false);
    }

    public function test_a_slack_channel_is_created_verified_after_a_successful_test_message(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $user = $this->userOn(SubscriptionPlan::Platinum);

        $this->actingAs($user)->post(route('alert-channels.store'), ['type' => 'slack', 'name' => 'Ops Slack', 'webhook_url' => self::SLACK])
            ->assertRedirect(route('alert-channels.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('webhook_secret');

        $channel = AlertChannel::sole();
        $this->assertSame(AlertChannelType::Slack, $channel->type);
        $this->assertTrue($channel->is_verified);
        $this->assertSame(self::SLACK, $channel->config['webhook_url']);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SLACK && str_contains($request->data()['text'], 'Ops Slack'));
    }

    public function test_a_channel_whose_test_message_fails_is_not_created(): void
    {
        Http::fake(['discord.com/*' => Http::response('nope', 404)]);

        $this->actingAs($this->userOn(SubscriptionPlan::Platinum))->post(route('alert-channels.store'), ['type' => 'discord', 'name' => 'Dead hook', 'webhook_url' => self::DISCORD])
            ->assertSessionHasErrors('webhook_url');

        $this->assertDatabaseCount('alert_channels', 0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidUrls(): array
    {
        return [
            'slack: wrong host' => ['slack', 'https://evil.example.com/services/T0/B0/x'],
            'slack: http' => ['slack', 'http://hooks.slack.com/services/T0/B0/x'],
            'slack: lookalike host' => ['slack', 'https://hooks.slack.com.evil.test/services/T0/B0/x'],
            'discord: wrong path' => ['discord', 'https://discord.com/api/other/123/x'],
            'discord: wrong host' => ['discord', 'https://evil.example.com/api/webhooks/123/x'],
            'webhook: private ip' => ['webhook', 'http://127.0.0.1/hook'],
            'webhook: metadata' => ['webhook', 'http://169.254.169.254/latest/'],
            'webhook: host resolving privately' => ['webhook', 'https://internal.example.com/hook'],
            'webhook: ftp' => ['webhook', 'ftp://hooks.example.com/x'],
            'webhook: missing' => ['webhook', ''],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_it_rejects_unsafe_or_malformed_urls_without_sending_anything(string $type, string $url): void
    {
        $this->actingAs($this->userOn(SubscriptionPlan::Platinum))->post(route('alert-channels.store'), ['type' => $type, 'name' => 'X', 'webhook_url' => $url])
            ->assertSessionHasErrors('webhook_url');

        $this->assertDatabaseCount('alert_channels', 0);
        Http::assertNothingSent();
    }

    public function test_a_webhook_gets_a_one_time_secret_and_the_url_stays_masked(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 200)]);
        $user = $this->userOn(SubscriptionPlan::Platinum);

        $response = $this->actingAs($user)->post(route('alert-channels.store'), ['type' => 'webhook', 'name' => 'My hook', 'webhook_url' => 'https://hooks.example.com/incoming/abc123456789']);

        $secret = AlertChannel::sole()->config['secret'];
        $this->assertSame(40, strlen($secret));
        $response->assertSessionHas('webhook_secret', $secret);

        $this->actingAs($user)->withSession(['webhook_secret' => $secret])->get(route('alert-channels.index'))->assertOk()->assertSee($secret);
        $this->actingAs($user)->get(route('alert-channels.index'))
            ->assertOk()
            ->assertDontSee($secret)
            ->assertDontSee('abc123456789')
            ->assertSee('hooks.example.com/…6789');
    }

    public function test_the_secret_part_of_slack_and_discord_urls_is_never_shown(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);
        AlertChannel::factory()->for($user)->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => self::SLACK]]);
        AlertChannel::factory()->for($user)->create(['name' => 'Discord one', 'type' => AlertChannelType::Discord, 'config' => ['webhook_url' => self::DISCORD]]);

        $this->actingAs($user)->get(route('alert-channels.index'))->assertOk()
            ->assertDontSee('secretpart')->assertDontSee('secret-token')
            ->assertSee('hooks.slack.com/…1234')->assertSee('discord.com/…abcd');
    }

    public function test_the_same_webhook_url_cannot_be_added_twice(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $user = $this->userOn(SubscriptionPlan::Platinum);
        $payload = ['type' => 'slack', 'name' => 'A', 'webhook_url' => self::SLACK];

        $this->actingAs($user)->post(route('alert-channels.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('alert-channels.store'), [...$payload, 'webhook_url' => strtoupper(self::SLACK)])->assertSessionHasErrors('webhook_url');
        $this->assertDatabaseCount('alert_channels', 1);
    }

    public function test_telegram_needs_a_configured_bot_and_creates_a_pending_channel_with_a_link_code(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);

        $this->actingAs($user)->post(route('alert-channels.store'), ['type' => 'telegram', 'name' => 'TG'])->assertSessionHasErrors('type');

        config()->set('monitoring.telegram.bot_token', '123:ABC');
        config()->set('monitoring.telegram.bot_username', 'MonitoringTestBot');
        $this->actingAs($user)->post(route('alert-channels.store'), ['type' => 'telegram', 'name' => 'TG'])->assertSessionHasNoErrors();

        $channel = AlertChannel::sole();
        $this->assertFalse($channel->is_verified);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $channel->config['link_code']);
        Http::assertNothingSent();

        $this->actingAs($user)->get(route('alert-channels.index'))->assertSee('/start '.$channel->config['link_code'], false)->assertSee('https://t.me/MonitoringTestBot?start='.$channel->config['link_code'], false);
    }

    public function test_a_pending_telegram_channel_can_get_a_new_code(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);
        $channel = AlertChannel::factory()->for($user)->unverified()->create(['type' => AlertChannelType::Telegram, 'config' => ['link_code' => 'AAAAAAAA', 'link_code_expires_at' => now()->subHour()->timestamp]]);

        $this->actingAs($user)->post(route('alert-channels.resend', $channel))->assertSessionHas('success');

        $fresh = $channel->fresh();
        $this->assertNotSame('AAAAAAAA', $fresh->config['link_code']);
        $this->assertGreaterThan(now()->timestamp, $fresh->config['link_code_expires_at']);
    }

    public function test_the_test_button_sends_through_the_channel_and_reports_failures(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);
        $channel = AlertChannel::factory()->for($user)->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => self::SLACK]]);

        $status = 200;
        Http::fake(['hooks.slack.com/*' => function () use (&$status) {
            return Http::response('x', $status);
        }]);
        $this->actingAs($user)->post(route('alert-channels.test', $channel))->assertSessionHas('success');
        Http::assertSentCount(1);

        $status = 410;
        $this->actingAs($user)->post(route('alert-channels.test', $channel))->assertSessionHas('error');
    }

    public function test_a_monitor_going_down_posts_to_its_assigned_slack_channel(): void
    {
        $user = $this->userOn(SubscriptionPlan::Platinum);
        $channel = AlertChannel::factory()->for($user)->create(['type' => AlertChannelType::Slack, 'config' => ['webhook_url' => self::SLACK]]);
        $monitor = Monitor::factory()->for($user)->up()->create(['url' => 'http://hooks.example.com/']);
        $monitor->alertChannels()->attach($channel);
        $this->travelBack();
        Http::fake([
            'hooks.slack.com/*' => Http::response('ok'),
            'hooks.example.com/*' => Http::response('', 503),
        ]);

        $runner = app(MonitorCheckRunner::class);
        $runner->run($monitor->fresh());
        $runner->run($monitor->fresh());

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SLACK && str_contains($request->data()['text'], $monitor->name));
    }
}
