<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Services\AppealResponseDrafter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppealResponseDrafterTest extends TestCase
{
    use RefreshDatabase;

    private function makeAppeal(): UserReportAppeal
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = UserReport::create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'reason' => ReportReason::Harassment,
        ]);

        return UserReportAppeal::create([
            'user_id' => $reported->id,
            'user_report_id' => $report->id,
            'message' => 'Nem én voltam, kérem vizsgálják felül.',
        ]);
    }

    public function test_draft_returns_null_without_an_api_key(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $draft = app(AppealResponseDrafter::class)->draft($this->makeAppeal(), true);

        $this->assertNull($draft);
    }

    public function test_draft_returns_the_claude_response_text(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Örülünk, hogy tisztázódott a helyzet, a fiókod ismét aktív.'],
                ],
            ], 200),
        ]);

        $draft = app(AppealResponseDrafter::class)->draft($this->makeAppeal(), true);

        $this->assertSame('Örülünk, hogy tisztázódott a helyzet, a fiókod ismét aktív.', $draft);
    }

    public function test_draft_returns_null_when_the_api_call_fails(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'down'], 500),
        ]);

        $draft = app(AppealResponseDrafter::class)->draft($this->makeAppeal(), false);

        $this->assertNull($draft);
    }

    public function test_translate_returns_the_claude_response_text(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Glad it got sorted out, your account is active again.'],
                ],
            ], 200),
        ]);

        $translated = app(AppealResponseDrafter::class)->translate('Örülünk, hogy tisztázódott a helyzet.', 'en');

        $this->assertSame('Glad it got sorted out, your account is active again.', $translated);
    }

    public function test_translate_returns_null_for_empty_text(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();

        $translated = app(AppealResponseDrafter::class)->translate('   ', 'en');

        $this->assertNull($translated);
    }

    public function test_translate_returns_null_without_an_api_key(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $translated = app(AppealResponseDrafter::class)->translate('Szia!', 'en');

        $this->assertNull($translated);
    }

    public function test_translate_returns_null_when_the_api_call_fails(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'down'], 500),
        ]);

        $translated = app(AppealResponseDrafter::class)->translate('Szia!', 'en');

        $this->assertNull($translated);
    }
}
