<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreateInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Jobs\SendInvoiceJob;
use App\Mail\InvoiceReconciliationAlert;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use App\Services\InvoiceReconciliationService;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class InvoiceReconciliationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // reconcile() az orphanedPayments()-en keresztül a "payments"
        // DynamoDB táblát is olvassa (day_bucket GSI).
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    private function billingAccount(): BillingAccount
    {
        return BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);
    }

    private function invoice(array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'billing_account_id' => $this->billingAccount()->id,
            'idempotency_key' => 'reconcile-test-'.uniqid(),
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Pending,
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 1000,
        ], $overrides));
    }

    public function test_auto_fix_resets_failed_invoices_and_redispatches_create_invoice_job(): void
    {
        Bus::fake([CreateInvoiceJob::class]);

        $invoice = $this->invoice([
            'status' => InvoiceStatus::Failed,
            'failure_reason' => 'Régi hiba.',
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['failed_invoices']);

        $fresh = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Pending, $fresh->status);
        $this->assertNull($fresh->failure_reason);

        Bus::assertDispatched(
            CreateInvoiceJob::class,
            fn (CreateInvoiceJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    public function test_auto_fix_redispatches_create_invoice_job_for_stuck_pending_invoices(): void
    {
        Bus::fake([CreateInvoiceJob::class]);

        $invoice = $this->invoice(['status' => InvoiceStatus::Pending]);
        // created_at nincs a $fillable-ben (mint minden Eloquent modellnél) -
        // létrehozás után, forceFill()-lel állítjuk a "2 óránál régebbi"
        // állapotot, amit a stuckPendingInvoices() keres.
        $invoice->forceFill(['created_at' => Carbon::now()->subHours(3)])->save();

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['stuck_pending']);
        // A stuck_pending javítás nem módosítja az állapotot (már "pending") - csak újra dispatch-eli.
        $this->assertSame(InvoiceStatus::Pending, $invoice->fresh()->status);

        Bus::assertDispatched(
            CreateInvoiceJob::class,
            fn (CreateInvoiceJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    public function test_auto_fix_redispatches_archive_job_for_unarchived_invoices(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class]);

        $invoice = $this->invoice([
            'status' => InvoiceStatus::Issued,
            'issued_at' => Carbon::now()->subHours(3),
            'pdf_path' => null,
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['unarchived']);

        Bus::assertDispatched(
            ArchiveInvoicePdfJob::class,
            fn (ArchiveInvoicePdfJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    public function test_auto_fix_redispatches_send_job_for_unsent_invoices(): void
    {
        Bus::fake([SendInvoiceJob::class]);

        $invoice = $this->invoice([
            'status' => InvoiceStatus::Issued,
            'issued_at' => Carbon::now()->subHours(3),
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['unsent']);

        Bus::assertDispatched(
            SendInvoiceJob::class,
            fn (SendInvoiceJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    public function test_auto_fix_clears_failed_cancellation_and_redispatches_cancel_job(): void
    {
        Bus::fake([CancelInvoiceJob::class]);

        $invoice = $this->invoice([
            'status' => InvoiceStatus::Issued,
            'cancellation_failed_at' => now(),
            'cancellation_failure_reason' => 'Régi hiba.',
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['failed_cancellations']);

        $fresh = $invoice->fresh();
        $this->assertNull($fresh->cancellation_failed_at);
        $this->assertNull($fresh->cancellation_failure_reason);

        Bus::assertDispatched(
            CancelInvoiceJob::class,
            fn (CancelInvoiceJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    public function test_auto_fix_clears_failed_send_and_redispatches_send_job(): void
    {
        Bus::fake([SendInvoiceJob::class]);

        $invoice = $this->invoice([
            'status' => InvoiceStatus::Issued,
            'issued_at' => now(),
            'send_failed_at' => now(),
            'send_failure_reason' => 'Régi hiba.',
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        // Ez az Invoice EGYSZERRE unsent (issued, nincs elküldve) ÉS
        // failed_sends (van send_failed_at) - mindkét kategória a
        // SendInvoiceJob-ot dispatch-eli rá, ez szándékosan biztonságos
        // (a job maga idempotens).
        $this->assertSame(1, $fixed['failed_sends']);

        $fresh = $invoice->fresh();
        $this->assertNull($fresh->send_failed_at);
        $this->assertNull($fresh->send_failure_reason);
    }

    public function test_auto_fix_resets_failed_partial_credit_notes_and_redispatches_the_job(): void
    {
        Bus::fake([CreatePartialCreditNoteJob::class]);

        $creditNote = $this->invoice([
            'type' => InvoiceType::CreditNote,
            'related_invoice_id' => $this->invoice()->id,
            'status' => InvoiceStatus::Failed,
            'failure_reason' => 'Régi hiba.',
        ]);

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['failed_partial_credit_notes']);

        $fresh = $creditNote->fresh();
        $this->assertSame(InvoiceStatus::Pending, $fresh->status);
        $this->assertNull($fresh->failure_reason);

        Bus::assertDispatched(
            CreatePartialCreditNoteJob::class,
            fn (CreatePartialCreditNoteJob $job) => $job->invoiceId === $creditNote->id,
        );
    }

    public function test_auto_fix_redispatches_the_job_for_stuck_pending_partial_credit_notes(): void
    {
        Bus::fake([CreatePartialCreditNoteJob::class]);

        $creditNote = $this->invoice([
            'type' => InvoiceType::CreditNote,
            'related_invoice_id' => $this->invoice()->id,
            'status' => InvoiceStatus::Pending,
        ]);
        $creditNote->forceFill(['created_at' => Carbon::now()->subHours(3)])->save();

        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(1, $fixed['stuck_pending_partial_credit_notes']);
        $this->assertSame(InvoiceStatus::Pending, $creditNote->fresh()->status);

        Bus::assertDispatched(
            CreatePartialCreditNoteJob::class,
            fn (CreatePartialCreditNoteJob $job) => $job->invoiceId === $creditNote->id,
        );
    }

    public function test_auto_fix_never_touches_orphaned_payments(): void
    {
        $service = app(InvoiceReconciliationService::class);
        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(0, $fixed['orphaned_payments']);
    }

    public function test_orphaned_payments_reports_only_recent_uninvoiced_payments(): void
    {
        $payments = app(PaymentRecordService::class);
        $userId = User::factory()->create()->id;

        $this->travelTo(now()->subDays(3));
        $payments->log($userId, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_too_old']);
        $this->travelBack();

        $payments->log($userId, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_orphan']);
        $payments->log($userId, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_invoiced']);
        $payments->log($userId, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_FAILED, ['stripe_payment_intent_id' => 'pi_failed']);
        $this->invoice(['stripe_payment_intent_id' => 'pi_invoiced']);

        $orphans = app(InvoiceReconciliationService::class)->orphanedPayments(48);

        $this->assertSame(['pi_orphan'], array_column($orphans, 'stripe_payment_intent_id'));
    }

    public function test_orphaned_payments_look_back_over_the_whole_report_window_by_default(): void
    {
        config(['invoicing.reconciliation.report_window_days' => 30]);
        $payments = app(PaymentRecordService::class);
        $userId = User::factory()->create()->id;

        $this->travelTo(now()->subDays(10));
        $payments->log($userId, PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_ten_days']);
        $this->travelBack();
        $this->travelTo(now()->subDays(31));
        $payments->log($userId, PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL, PaymentRecordService::STATUS_SUCCEEDED, ['stripe_payment_intent_id' => 'pi_outside_window']);
        $this->travelBack();

        $orphans = app(InvoiceReconciliationService::class)->orphanedPayments();

        $this->assertSame(['pi_ten_days'], array_column($orphans, 'stripe_payment_intent_id'));
    }

    private function deferredRefund(string $paymentIntentId, int $amount, ?Invoice $invoice = null): Refund
    {
        $refund = Refund::create([
            'user_id' => User::factory()->create()->id,
            'invoice_id' => $invoice?->id,
            'stripe_payment_intent_id' => $paymentIntentId,
            'provider' => 'stripe',
            'provider_refund_id' => 're_'.uniqid(),
            'reason' => RefundReason::Goodwill,
            'rule_code' => RefundRuleCode::DefaultGoodwillProrata,
            'amount' => $amount,
            'currency' => 'HUF',
            'status' => 'processed',
            'requested_at' => now(),
            'processed_at' => now(),
        ]);
        $refund->forceFill(['created_at' => Carbon::now()->subHours(3)])->save();

        return $refund;
    }

    /**
     * A visszatérítés a számla kiállítása előtt történt: amint a kifizetésnek
     * van kiállított számlája, az autoFix() elindítja a helyesbítést.
     */
    public function test_auto_fix_documents_a_refund_made_before_its_invoice_was_issued(): void
    {
        Bus::fake();
        $invoice = $this->invoice([
            'status' => InvoiceStatus::Sent,
            'provider_invoice_id' => 'billingo_1',
            'stripe_payment_intent_id' => 'pi_early_refund',
            'total' => 1000,
        ]);
        $invoice->items()->create(['name' => 'Előfizetés', 'quantity' => 1, 'unit' => 'db', 'unit_price' => 1000, 'unit_price_type' => 'gross', 'vat_rate' => '27%', 'net_amount' => 787, 'gross_amount' => 1000]);
        $refund = $this->deferredRefund('pi_early_refund', 400);
        $service = app(InvoiceReconciliationService::class);

        $result = $service->reconcile();
        $this->assertSame([$refund->id], $result['undocumented_refunds']->pluck('id')->all());

        $fixed = $service->autoFix($result);

        $this->assertSame(1, $fixed['undocumented_refunds']);
        $this->assertSame($invoice->id, $refund->fresh()->invoice_id);
        $this->assertSame(-400, Invoice::where('idempotency_key', 'stripe_refund:'.$refund->provider_refund_id)->sole()->total);
        Bus::assertDispatched(CreatePartialCreditNoteJob::class);
        $this->assertTrue($service->reconcile()['undocumented_refunds']->isEmpty());
    }

    public function test_a_refund_whose_payment_still_has_no_issued_invoice_stays_reported(): void
    {
        Bus::fake();
        $this->invoice(['stripe_payment_intent_id' => 'pi_still_pending']);
        $refund = $this->deferredRefund('pi_still_pending', 400);
        $service = app(InvoiceReconciliationService::class);

        $fixed = $service->autoFix($service->reconcile());

        $this->assertSame(0, $fixed['undocumented_refunds']);
        $this->assertNull($refund->fresh()->invoice_id);
        $this->assertSame([$refund->id], $service->reconcile()['undocumented_refunds']->pluck('id')->all());
        Bus::assertNotDispatched(CancelInvoiceJob::class);
        Bus::assertNotDispatched(CreatePartialCreditNoteJob::class);
    }

    public function test_amount_mismatches_lists_issued_invoices_whose_provider_total_differs_from_the_collected_amount(): void
    {
        $mismatch = $this->invoice(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'total' => 252730, 'provider_total' => 252700]);
        $this->invoice(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'total' => 199000, 'provider_total' => 199000]);
        $this->invoice(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'total' => 199000, 'provider_total' => null]);

        $mismatches = app(InvoiceReconciliationService::class)->amountMismatches();

        $this->assertSame([$mismatch->id], $mismatches->pluck('id')->all());
        $this->assertStringContainsString('252730', $mismatches->first()->amount_mismatch_detail);
        $this->assertStringContainsString('252700', $mismatches->first()->amount_mismatch_detail);
    }

    public function test_the_admin_page_and_the_alert_mail_show_undocumented_refunds_and_amount_mismatches(): void
    {
        $this->invoice(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'total' => 252730, 'provider_total' => 252700]);
        $refund = $this->deferredRefund('pi_waiting', 400);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.reconciliation.index'))
            ->assertOk()
            ->assertSee(__('admin.reconciliation.undocumented_refunds'))
            ->assertSee($refund->provider_refund_id)
            ->assertSee(__('admin.reconciliation.amount_mismatches'))
            ->assertSee('252700');

        $mail = (new InvoiceReconciliationAlert(app(InvoiceReconciliationService::class)->reconcile()))->render();

        $this->assertStringContainsString($refund->provider_refund_id, $mail);
        $this->assertStringContainsString('252700', $mail);
    }

    /**
     * Kiállított, 3 órája létrehozott számla (a kártya-ország lekérdezésének
     * ideje már letelt) helybizonyítékkal.
     */
    private function evidenceInvoice(array $overrides = []): Invoice
    {
        $this->travelTo(now()->subHours(3));
        $invoice = $this->invoice(array_merge(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'tax_country' => 'DE'], $overrides));
        $this->travelBack();

        return $invoice;
    }

    public function test_location_evidence_mismatches_lists_issued_invoices_whose_billing_country_no_evidence_confirms(): void
    {
        app()->setLocale('en');
        $contradicted = $this->evidenceInvoice(['card_country' => 'AT', 'ip_country' => 'AT']);
        $withoutEvidence = $this->evidenceInvoice();
        $this->evidenceInvoice(['card_country' => 'DE', 'ip_country' => 'AT']);
        $this->evidenceInvoice(['card_country' => 'LT', 'ip_country' => 'DE']);
        $this->evidenceInvoice(['tax_country' => null]);
        $this->invoice(['status' => InvoiceStatus::Sent, 'issued_at' => now(), 'tax_country' => 'DE', 'card_country' => 'AT']);

        $mismatches = app(InvoiceReconciliationService::class)->locationEvidenceMismatches();

        $this->assertEqualsCanonicalizing([$contradicted->id, $withoutEvidence->id], $mismatches->pluck('id')->all());
        $this->assertSame('Billing address: DE, card: AT, IP: AT', $mismatches->firstWhere('id', $contradicted->id)->location_evidence_detail);
    }

    /**
     * Egy átnézett eset (pl. külföldi kártyás hazai vevő) ne jelenjen meg
     * minden megújításkor újra - de csak ugyanarra a kártya-országra.
     */
    public function test_a_reviewed_location_evidence_covers_the_customers_later_invoices_with_the_same_card_country(): void
    {
        $reviewed = $this->evidenceInvoice(['card_country' => 'LT']);
        $reviewed->forceFill(['location_evidence_reviewed_at' => now()])->save();
        $this->evidenceInvoice(['billing_account_id' => $reviewed->billing_account_id, 'card_country' => 'LT']);
        $otherCard = $this->evidenceInvoice(['billing_account_id' => $reviewed->billing_account_id, 'card_country' => 'US']);
        $otherCustomer = $this->evidenceInvoice(['card_country' => 'LT']);

        $mismatches = app(InvoiceReconciliationService::class)->locationEvidenceMismatches();

        $this->assertEqualsCanonicalizing([$otherCard->id, $otherCustomer->id], $mismatches->pluck('id')->all());
    }

    public function test_a_billing_admin_marks_the_location_evidence_of_an_invoice_reviewed(): void
    {
        $invoice = $this->evidenceInvoice(['card_country' => 'AT']);
        $this->freezeTime();

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->post(route('admin.reconciliation.location-evidence.review', $invoice->id))
            ->assertRedirect(route('admin.reconciliation.index'))
            ->assertSessionHas('success', __('admin.reconciliation.location_evidence_reviewed', ['id' => $invoice->id]));

        $this->assertSame(now()->toDateTimeString(), $invoice->fresh()->location_evidence_reviewed_at->toDateTimeString());
    }

    public function test_a_user_admin_cannot_mark_location_evidence_reviewed(): void
    {
        $invoice = $this->evidenceInvoice(['card_country' => 'AT']);

        $this->actingAs(User::factory()->useradmin()->create())
            ->post(route('admin.reconciliation.location-evidence.review', $invoice->id))
            ->assertForbidden();

        $this->assertNull($invoice->fresh()->location_evidence_reviewed_at);
    }

    public function test_the_admin_page_and_the_alert_mail_show_location_evidence_mismatches(): void
    {
        $invoice = $this->evidenceInvoice(['card_country' => 'AT', 'ip_country' => 'CH']);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.reconciliation.index'))
            ->assertSee(__('admin.reconciliation.location_evidence_mismatches'))
            ->assertSee(route('admin.reconciliation.location-evidence.review', $invoice->id));

        $mail = (new InvoiceReconciliationAlert(app(InvoiceReconciliationService::class)->reconcile()))->render();

        $this->assertStringContainsString(__('mail-notifications.invoice_reconciliation_alert.location_evidence_mismatches_heading', ['count' => 1]), $mail);
        $this->assertStringContainsString('Számlázási cím: DE, kártya: AT, IP: CH', $mail);
    }
}
