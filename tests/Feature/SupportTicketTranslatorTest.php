<?php

namespace Tests\Feature;

use App\Enums\AiUsageFeature;
use App\Models\AiTokenUsageLog;
use App\Services\SupportTicketTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lásd App\Services\SupportTicketTranslator: a nem magyar hibabejelentés
 * magyarra fordítása (a Claude API Http::fake-kel kiváltva).
 */
class SupportTicketTranslatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.api_key' => 'test-key']);
        Http::preventStrayRequests();
    }

    private function fakeClaude(string $text): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 20, 'output_tokens' => 10],
        ])]);
    }

    public function test_it_returns_the_trimmed_translation_and_sends_the_original_text(): void
    {
        $this->fakeClaude("  Nem tudok belépni.\n");

        $result = app(SupportTicketTranslator::class)->translateToHungarian('I cannot log in.', 'en');

        $this->assertSame('Nem tudok belépni.', $result);
        Http::assertSent(fn (Request $request) => $request['messages'][0]['content'] === 'I cannot log in.'
            && str_contains($request['system'], 'magyar nyelvre')
            && $request['max_tokens'] === 800);
    }

    public function test_the_usage_is_logged_under_the_ticket_translate_feature(): void
    {
        $this->fakeClaude('Szia');

        app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en');

        $this->assertDatabaseHas('ai_token_usage_logs', [
            'feature' => AiUsageFeature::TicketTranslate->value,
            'total_tokens' => 30,
        ]);
    }

    public function test_hungarian_source_is_not_translated(): void
    {
        $result = app(SupportTicketTranslator::class)->translateToHungarian('Nem tudok belépni.', 'hu');

        $this->assertNull($result);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonHungarianLocales(): array
    {
        return ['german' => ['de'], 'french' => ['fr'], 'spanish' => ['es'], 'arabic' => ['ar'], 'english' => ['en']];
    }

    #[DataProvider('nonHungarianLocales')]
    public function test_every_other_locale_is_translated(string $locale): void
    {
        $this->fakeClaude('Fordítás');

        $this->assertSame('Fordítás', app(SupportTicketTranslator::class)->translateToHungarian('Hallo', $locale));
    }

    public function test_blank_text_is_not_sent_to_the_api(): void
    {
        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian("  \n ", 'en'));
        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian('', 'en'));

        Http::assertNothingSent();
    }

    public function test_without_an_api_key_it_returns_null_without_a_request(): void
    {
        config(['services.anthropic.api_key' => null]);

        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en'));

        Http::assertNothingSent();
    }

    public function test_an_empty_model_answer_gives_null(): void
    {
        $this->fakeClaude('   ');

        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en'));
    }

    public function test_a_very_long_translation_is_cut_to_4000_characters(): void
    {
        $this->fakeClaude(str_repeat('a', 5000));

        $result = app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en');

        $this->assertSame(4000, mb_strlen($result));
    }

    public function test_an_api_failure_is_swallowed_and_logged_and_gives_null(): void
    {
        Log::spy();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'overloaded']], 400)]);

        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en'));

        Log::shouldHaveReceived('warning')->with('Support ticket fordítás sikertelen', \Mockery::on(fn (array $context) => $context['source_locale'] === 'en'));
        $this->assertSame(0, AiTokenUsageLog::count());
    }

    public function test_a_connection_failure_gives_null(): void
    {
        Http::fake(['api.anthropic.com/*' => fn () => throw new ConnectionException('timeout')]);

        $this->assertNull(app(SupportTicketTranslator::class)->translateToHungarian('Hello', 'en'));
    }

    public function test_after_a_hard_failure_the_api_is_not_called_again(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401)]);
        $translator = app(SupportTicketTranslator::class);

        $this->assertNull($translator->translateToHungarian('Hello', 'en'));
        $this->assertNull($translator->translateToHungarian('Hello again', 'en'));

        Http::assertSentCount(1);
    }
}
