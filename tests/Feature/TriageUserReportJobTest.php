<?php

namespace Tests\Feature;

use App\Enums\ReportPriority;
use App\Enums\ReportReason;
use App\Jobs\TriageUserReportJob;
use App\Models\User;
use App\Models\UserReport;
use App\Services\ClaudeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TriageUserReportJobTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Harassment,
            'description' => 'Ismételt fenyegető üzenetek.',
        ]);
    }

    public function test_it_is_a_no_op_without_an_api_key(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $report = $this->makeReport();

        (new TriageUserReportJob($report))->handle(app(ClaudeClient::class));

        $this->assertNull($report->fresh()->ai_priority);
    }

    public function test_it_sets_the_priority_and_summary_from_a_valid_response(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => '{"priority": "high", "summary": "Ismételt zaklatásra utaló minta."}'],
                ],
            ], 200),
        ]);

        $report = $this->makeReport();

        (new TriageUserReportJob($report))->handle(app(ClaudeClient::class));

        $report->refresh();
        $this->assertSame(ReportPriority::High, $report->ai_priority);
        $this->assertSame('Ismételt zaklatásra utaló minta.', $report->ai_summary);
    }

    public function test_it_extracts_json_from_a_markdown_code_fence(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "```json\n{\"priority\": \"low\", \"summary\": \"Alaptalannak tűnik.\"}\n```"],
                ],
            ], 200),
        ]);

        $report = $this->makeReport();

        (new TriageUserReportJob($report))->handle(app(ClaudeClient::class));

        $this->assertSame(ReportPriority::Low, $report->fresh()->ai_priority);
    }

    public function test_it_does_not_fail_the_job_on_an_invalid_response(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Ez nem is JSON.'],
                ],
            ], 200),
        ]);

        $report = $this->makeReport();

        (new TriageUserReportJob($report))->handle(app(ClaudeClient::class));

        $this->assertNull($report->fresh()->ai_priority);
    }

    public function test_it_does_not_fail_the_job_when_the_api_call_fails(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => 'down'], 500),
        ]);

        $report = $this->makeReport();

        (new TriageUserReportJob($report))->handle(app(ClaudeClient::class));

        $this->assertNull($report->fresh()->ai_priority);
    }
}
