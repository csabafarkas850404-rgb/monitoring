<?php

namespace Tests\Feature;

use App\Enums\AiUsageFeature;
use App\Services\ClaudeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClaudeClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_not_configured_without_an_api_key(): void
    {
        config()->set('services.anthropic.api_key', null);

        $this->assertFalse(app(ClaudeClient::class)->isConfigured());
    }

    public function test_it_is_configured_with_an_api_key(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');

        $this->assertTrue(app(ClaudeClient::class)->isConfigured());
    }

    public function test_complete_sends_the_expected_request_and_extracts_the_text(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        config()->set('services.anthropic.model', 'claude-sonnet-5');

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'A válasz szövege.'],
                ],
                'usage' => ['input_tokens' => 120, 'output_tokens' => 45],
            ], 200),
        ]);

        $result = app(ClaudeClient::class)->complete('rendszer prompt', 'user prompt', 500, AiUsageFeature::SupportChat);

        $this->assertSame('A válasz szövege.', $result);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->hasHeader('x-api-key', 'test-key')
                && $request['model'] === 'claude-sonnet-5'
                && $request['max_tokens'] === 500
                && $request['system'] === 'rendszer prompt'
                && $request['messages'][0]['content'] === 'user prompt';
        });

        $this->assertDatabaseHas('ai_token_usage_logs', [
            'feature' => AiUsageFeature::SupportChat->value,
            'model' => 'claude-sonnet-5',
            'input_tokens' => 120,
            'output_tokens' => 45,
            'total_tokens' => 165,
        ]);
    }

    public function test_complete_throws_on_a_failed_response(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'nope'], 401),
        ]);

        $this->expectException(RequestException::class);

        app(ClaudeClient::class)->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
    }

    public function test_is_configured_becomes_false_after_a_401_and_stays_true_configured_in_config(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        config()->set('services.anthropic.hard_failure_cooldown_minutes', 15);

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'nope'], 401),
        ]);

        $client = app(ClaudeClient::class);
        $this->assertTrue($client->isConfigured());

        try {
            $client->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
            // várt - lásd test_complete_throws_on_a_failed_response
        }

        $this->assertFalse($client->isConfigured(), 'egy 401 után isConfigured()-nek "nincs beállítva"-ként kell viselkednie');
    }

    public function test_is_configured_becomes_false_after_an_out_of_credit_response(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        config()->set('services.anthropic.hard_failure_cooldown_minutes', 15);

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'type' => 'error',
                'error' => [
                    'type' => 'invalid_request_error',
                    'message' => 'Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing to upgrade or purchase credits.',
                ],
            ], 400),
        ]);

        $client = app(ClaudeClient::class);

        try {
            $client->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
        }

        $this->assertFalse($client->isConfigured());
    }

    public function test_is_configured_stays_true_after_a_transient_5xx_failure(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        config()->set('services.anthropic.hard_failure_cooldown_minutes', 15);

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'down'], 500),
        ]);

        $client = app(ClaudeClient::class);

        try {
            $client->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
        }

        $this->assertTrue($client->isConfigured(), 'egy átmeneti 5xx hiba nem kapcsolhatja ki tartósan az AI-t');
    }

    public function test_is_configured_stays_true_after_a_400_that_is_not_about_credit(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        config()->set('services.anthropic.hard_failure_cooldown_minutes', 15);

        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'type' => 'error',
                'error' => ['type' => 'invalid_request_error', 'message' => 'max_tokens: field required'],
            ], 400),
        ]);

        $client = app(ClaudeClient::class);

        try {
            $client->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
        }

        $this->assertTrue($client->isConfigured());
    }

    public function test_a_client_error_is_not_retried(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error'], 400)]);

        try {
            app(ClaudeClient::class)->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
        }

        Http::assertSentCount(1);
    }

    public function test_an_overloaded_response_is_retried_once(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error'], 529)]);

        try {
            app(ClaudeClient::class)->complete('system', 'prompt', 500, AiUsageFeature::SupportChat);
        } catch (RequestException) {
        }

        Http::assertSentCount(2);
    }
}
