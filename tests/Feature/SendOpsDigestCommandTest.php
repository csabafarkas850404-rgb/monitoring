<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Enums\ReportReason;
use App\Enums\WithdrawalRequestStatus;
use App\Mail\OpsDailyDigest;
use App\Models\LoggedEvent;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WithdrawalRequest;
use App\Services\InvoiceReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendOpsDigestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_a_no_op_without_mail_error_addresses(): void
    {
        config()->set('mail.error_addresses', []);
        Mail::fake();

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_it_sends_the_digest_with_raw_stats_without_an_api_key(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();
        Mail::fake();

        app(ErrorRepository::class)->findOrCreate(ErrorData::fromThrowable(new \RuntimeException('Teszt hiba')));
        UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => User::factory()->create()->id,
            'reason' => ReportReason::Spam,
        ]);

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, function (OpsDailyDigest $mail) {
            return $mail->hasTo('ops@example.com')
                && $mail->stats['open_errors'] === 1
                && $mail->stats['pending_reports'] === 1
                && $mail->aiSummary === null;
        });
    }

    public function test_it_includes_an_ai_summary_when_configured(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Minden rendben, nincs teendő.'],
                ],
            ], 200),
        ]);
        Mail::fake();

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, fn (OpsDailyDigest $mail) => $mail->aiSummary === 'Minden rendben, nincs teendő.');
    }

    /**
     * Az automatikus visszatérítésből kimaradt elállási kérelmekre 14 napos
     * törvényi határidő vonatkozik - a napi összesítő emlékeztet rájuk.
     */
    public function test_it_reports_the_pending_withdrawal_requests_and_the_oldest_ones_age(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        config()->set('services.anthropic.api_key', null);
        Mail::fake();
        WithdrawalRequest::factory()->create(['requested_at' => now()->subDays(5)]);
        WithdrawalRequest::factory()->create(['requested_at' => now()->subDay()]);
        WithdrawalRequest::factory()->create(['requested_at' => now()->subDays(9), 'status' => WithdrawalRequestStatus::Refunded]);

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, function (OpsDailyDigest $mail): bool {
            $html = $mail->render();

            return $mail->stats['pending_withdrawals'] === 2
                && $mail->stats['oldest_pending_withdrawal_days'] === 5
                && str_contains($html, __('mail-notifications.ops_daily_digest.oldest_pending_withdrawal', ['days' => 5]))
                && str_contains($html, url('/admin/refunds'));
        });
    }

    /**
     * Egy .env-ben lecserélt, de a legacy listára fel nem vett price ID-n
     * futó előfizető fizet, de Free csomagot kap - ezt jelezni kell.
     */
    public function test_it_reports_active_subscriptions_on_an_unknown_price_id(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        config()->set('services.anthropic.api_key', null);
        config()->set('services.stripe.plans.standard', 'price_standard_new');
        config()->set('services.stripe.legacy_plans.standard', ['price_standard_old']);
        Mail::fake();
        $subscribe = fn (string $stripeId, string $status, string $priceId, array $extra = []) => User::factory()->create()->subscriptions()->create(array_merge(
            ['type' => 'default', 'stripe_id' => $stripeId, 'stripe_status' => $status, 'stripe_price' => $priceId, 'quantity' => 1],
            $extra,
        ));
        $subscribe('sub_current', 'active', 'price_standard_new');
        $subscribe('sub_legacy', 'active', 'price_standard_old');
        $subscribe('sub_unknown', 'active', 'price_forgotten');
        $subscribe('sub_unknown_ended', 'canceled', 'price_forgotten', ['ends_at' => now()->subDay()]);

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, fn (OpsDailyDigest $mail): bool => $mail->stats['subscriptions_with_unknown_price'] === 1
            && str_contains(strip_tags($mail->render()), str_replace('**', '', __('mail-notifications.ops_daily_digest.unknown_price_subscriptions_label'))));
    }

    public function test_it_reports_the_open_queue_and_command_errors(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        config()->set('services.anthropic.api_key', null);
        Mail::fake();
        LoggedEvent::create(['signature' => 'sig-job', 'origin' => 'console', 'level' => 'critical', 'message' => 'Job hiba', 'status' => 'OPEN']);
        LoggedEvent::create(['signature' => 'sig-resolved', 'origin' => 'console', 'level' => 'error', 'message' => 'Javítva', 'status' => 'RESOLVED']);

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, fn (OpsDailyDigest $mail): bool => $mail->stats['open_job_errors'] === 1
            && str_contains($mail->render(), 'logged_events'));
    }

    /**
     * A számla-egyeztetés eredménye a "stripe_checked_at" időbélyeget (string) is
     * hordozza - az nem eltéréslista, a digest nem szállhat el rajta.
     */
    public function test_it_does_not_crash_when_the_reconciliation_result_has_a_stripe_checked_at_string(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        $this->partialMock(InvoiceReconciliationService::class, function ($mock) {
            $mock->shouldReceive('reconcile')->andReturn([
                'failed_invoices' => collect([1, 2]),
                'stripe_checked_at' => '2026-11-27T10:00:00+00:00',
            ]);
        });
        Mail::fake();

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, fn (OpsDailyDigest $mail) => $mail->stats['reconciliation_issues'] === 2);
    }
}
