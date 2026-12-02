<?php

namespace Tests\Feature;

use App\Enums\AiUsageFeature;
use App\Mail\AiTokenUsageAlert;
use App\Models\AiTokenUsageLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A napi "ai-usage:check-budget" parancs: a havi AI token-keret
 * 'alert_threshold_percent'-jének elérésekor emailt küld a
 * MAIL_ERROR_ADDRESSES címzetteknek - havonta legfeljebb egyszer.
 */
class CheckAiTokenUsageBudgetCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai-usage.monthly_token_budget' => 1000,
            'ai-usage.alert_threshold_percent' => 80,
            'mail.error_addresses' => ['ops@example.com'],
        ]);
    }

    private function useTokens(int $totalTokens): void
    {
        AiTokenUsageLog::create([
            'feature' => AiUsageFeature::SupportChat,
            'model' => 'claude-test',
            'input_tokens' => $totalTokens,
            'output_tokens' => 0,
            'total_tokens' => $totalTokens,
        ]);
    }

    public function test_usage_below_the_threshold_sends_no_alert(): void
    {
        Mail::fake();
        $this->travelTo('2026-09-15 08:05:00');
        $this->useTokens(799);

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_reaching_the_threshold_alerts_the_error_addresses_with_the_usage(): void
    {
        Mail::fake();
        $this->travelTo('2026-09-15 08:05:00');
        $this->useTokens(850);

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertQueued(AiTokenUsageAlert::class, fn (AiTokenUsageAlert $mail): bool => $mail->hasTo('ops@example.com')
            && $mail->usedTokens === 850
            && $mail->budget === 1000
            && $mail->usedPercent === 85.0
            && $mail->thresholdPercent === 80);
    }

    /**
     * Csak az adott hónap tokenjei számítanak - az előző havi felhasználás
     * nem vált ki riasztást.
     */
    public function test_tokens_used_in_an_earlier_month_do_not_count(): void
    {
        Mail::fake();
        $this->travelTo('2026-08-20 10:00:00');
        $this->useTokens(900);
        $this->travelTo('2026-09-15 08:05:00');

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_the_alert_is_sent_only_once_a_month(): void
    {
        Mail::fake();
        $this->travelTo('2026-09-15 08:05:00');
        $this->useTokens(850);
        $this->artisan('ai-usage:check-budget');
        $this->travelTo('2026-09-16 08:05:00');

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertQueuedCount(1);
    }

    public function test_the_alert_is_sent_again_in_the_next_month(): void
    {
        Mail::fake();
        $this->travelTo('2026-09-15 08:05:00');
        $this->useTokens(850);
        $this->artisan('ai-usage:check-budget');
        $this->travelTo('2026-10-15 08:05:00');
        $this->useTokens(850);

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertQueuedCount(2);
    }

    /**
     * Címzett nélkül nem jegyzi meg, hogy riasztott - így a
     * MAIL_ERROR_ADDRESSES beállítása után a következő futás még szól.
     */
    public function test_without_error_addresses_no_alert_is_sent_and_a_later_run_still_alerts(): void
    {
        Mail::fake();
        $this->travelTo('2026-09-15 08:05:00');
        $this->useTokens(850);
        config(['mail.error_addresses' => []]);
        $this->artisan('ai-usage:check-budget')->assertSuccessful();
        Mail::assertNothingQueued();
        config(['mail.error_addresses' => ['ops@example.com']]);

        $this->artisan('ai-usage:check-budget')->assertSuccessful();

        Mail::assertQueued(AiTokenUsageAlert::class);
    }

    public function test_the_alert_mail_shows_the_used_tokens_the_budget_and_the_percentage(): void
    {
        $html = (new AiTokenUsageAlert(usedTokens: 1_700_000, budget: 2_000_000, usedPercent: 85.0, thresholdPercent: 80))->render();

        $this->assertStringContainsString('1,700,000', $html);
        $this->assertStringContainsString('2,000,000', $html);
        $this->assertStringContainsString('85%', $html);
    }
}
