<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Mail\InvoiceReconciliationAlert;
use App\Models\BillingAccount;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use App\Services\InvoiceReconciliationService;
use App\Services\StripeLedgerReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Stripe\Collection as StripeCollection;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * A Stripe-oldali napi egyeztetés: a Stripe terhelései és visszatérítései a
 * számlákkal és a helyesbítő számlákkal szemben.
 */
class StripeLedgerReconciliationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['invoicing.reconciliation.stripe_check_enabled' => true, 'cashier.secret' => 'sk_test_x']);
    }

    protected function tearDown(): void
    {
        // A reconcile() az orphanedPayments()-en keresztül a DynamoDB payments táblát olvassa.
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    private function list(array $objects): StripeCollection
    {
        return StripeCollection::constructFrom(['object' => 'list', 'has_more' => false, 'data' => $objects]);
    }

    private function charge(string $paymentIntent, array $overrides = []): array
    {
        return array_merge([
            'object' => 'charge', 'id' => 'ch_'.$paymentIntent, 'payment_intent' => $paymentIntent, 'status' => 'succeeded', 'paid' => true,
            'amount' => 3500, 'currency' => 'huf', 'customer' => 'cus_x', 'created' => now()->subDay()->getTimestamp(),
        ], $overrides);
    }

    private function stripeRefund(string $paymentIntent, int $amount, string $status = 'succeeded', ?int $created = null): array
    {
        return ['object' => 'refund', 'id' => 're_'.uniqid(), 'payment_intent' => $paymentIntent, 'amount' => $amount, 'status' => $status, 'created' => $created ?? now()->subDay()->getTimestamp()];
    }

    /**
     * @param  list<array<string, mixed>>  $charges
     * @param  list<array<string, mixed>>  $refunds  a payment_intent szerinti lekérdezés ebből szűr
     */
    private function fakeStripe(array $charges = [], array $refunds = []): void
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->charges = Mockery::mock();
        $stripe->charges->shouldReceive('all')->andReturn($this->list($charges));
        $stripe->refunds = Mockery::mock();
        $stripe->refunds->shouldReceive('all')->andReturnUsing(function (array $params) use ($refunds): StripeCollection {
            $matching = isset($params['payment_intent'])
                ? array_values(array_filter($refunds, fn (array $refund): bool => $refund['payment_intent'] === $params['payment_intent']))
                : $refunds;

            return $this->list($matching);
        });
        $this->app->bind(StripeClient::class, fn () => $stripe);
    }

    private function invoice(string $paymentIntent, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'billing_account_id' => BillingAccount::create(['user_id' => User::factory()->create()->id, 'name' => 'Teszt Kft.'])->id,
            'idempotency_key' => 'ledger-'.uniqid(),
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Sent,
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 3500,
            'stripe_payment_intent_id' => $paymentIntent,
            'issued_at' => now()->subDay(),
        ], $overrides));
    }

    private function creditNote(Invoice $invoice, int $amount, InvoiceStatus $status = InvoiceStatus::Issued): Invoice
    {
        return $this->invoice('pi_credit_'.uniqid(), [
            'type' => InvoiceType::CreditNote, 'related_invoice_id' => $invoice->id, 'billing_account_id' => $invoice->billing_account_id,
            'stripe_payment_intent_id' => null, 'total' => -$amount, 'status' => $status,
        ]);
    }

    private function refreshChecks(): array
    {
        return app(StripeLedgerReconciliationService::class)->refresh();
    }

    public function test_a_charge_without_an_invoice_is_reported_but_an_invoiced_or_fresh_one_is_not(): void
    {
        $this->invoice('pi_invoiced');
        $user = User::factory()->create(['stripe_id' => 'cus_known']);
        $this->fakeStripe([
            $this->charge('pi_invoiced'),
            $this->charge('pi_missing', ['customer' => 'cus_known']),
            $this->charge('pi_fresh', ['created' => now()->subMinutes(20)->getTimestamp()]),
            $this->charge('pi_failed', ['status' => 'failed', 'paid' => false]),
            $this->charge('pi_zero', ['amount' => 0]),
        ]);

        $result = $this->refreshChecks();

        $this->assertSame([], $result['errors']);
        $this->assertCount(1, $result['unrecorded_charges']);
        $this->assertSame('pi_missing', $result['unrecorded_charges'][0]['payment_intent']);
        $this->assertSame($user->id, $result['unrecorded_charges'][0]['user_id']);
        $this->assertSame('HUF', $result['unrecorded_charges'][0]['currency']);
    }

    public function test_refunds_must_equal_the_credit_notes_in_both_directions(): void
    {
        $matching = $this->invoice('pi_ok');
        $this->creditNote($matching, 1000);
        $notDocumented = $this->invoice('pi_not_documented');
        $overDocumented = $this->invoice('pi_over_documented');
        $this->creditNote($overDocumented, 3500);
        $this->fakeStripe(refunds: [
            $this->stripeRefund('pi_ok', 1000),
            $this->stripeRefund('pi_not_documented', 800),
            $this->stripeRefund('pi_over_documented', 3500, 'failed'),
        ]);

        $mismatches = collect($this->refreshChecks()['refund_mismatches'])->keyBy('payment_intent');

        $this->assertEqualsCanonicalizing(['pi_not_documented', 'pi_over_documented'], $mismatches->keys()->all());
        $this->assertSame(800, $mismatches['pi_not_documented']['stripe_refunded']);
        $this->assertSame(0, $mismatches['pi_not_documented']['documented']);
        $this->assertSame($notDocumented->id, $mismatches['pi_not_documented']['invoice_id']);
        $this->assertSame(0, $mismatches['pi_over_documented']['stripe_refunded']);
        $this->assertSame(3500, $mismatches['pi_over_documented']['documented']);
    }

    public function test_refunds_already_reported_by_another_check_are_skipped(): void
    {
        $inProgress = $this->invoice('pi_in_progress');
        $this->creditNote($inProgress, 500, InvoiceStatus::Pending);
        $failedCancellation = $this->invoice('pi_cancel_failed', ['cancellation_failed_at' => now()]);
        $this->invoice('pi_deferred');
        Refund::create([
            'user_id' => User::factory()->create()->id, 'invoice_id' => null, 'stripe_payment_intent_id' => 'pi_deferred', 'provider' => 'stripe',
            'provider_refund_id' => 're_deferred', 'reason' => RefundReason::Goodwill, 'rule_code' => RefundRuleCode::DefaultGoodwillProrata,
            'amount' => 700, 'currency' => 'HUF', 'status' => 'processed', 'requested_at' => now(),
        ]);
        $this->fakeStripe(refunds: [
            $this->stripeRefund('pi_in_progress', 500),
            $this->stripeRefund('pi_cancel_failed', 3500),
            $this->stripeRefund('pi_deferred', 700),
            $this->stripeRefund('pi_no_invoice', 900),
            $this->stripeRefund('pi_recent', 100, created: now()->subMinutes(10)->getTimestamp()),
        ]);
        $this->invoice('pi_recent');

        $this->assertSame([], $this->refreshChecks()['refund_mismatches']);
        $this->assertNotNull($failedCancellation->cancellation_failed_at);
    }

    public function test_a_stripe_failure_is_reported_as_a_check_error_not_as_all_clear(): void
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->charges = Mockery::mock();
        $stripe->charges->shouldReceive('all')->andThrow(new \RuntimeException('Invalid API Key provided'));
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $result = $this->refreshChecks();

        $this->assertSame(['Invalid API Key provided'], $result['errors']);
        $this->assertTrue(app(InvoiceReconciliationService::class)->hasIssues(app(InvoiceReconciliationService::class)->reconcile()));
    }

    public function test_reconcile_reads_the_stored_result_without_calling_stripe_and_the_pages_show_it(): void
    {
        $this->invoice('pi_invoiced');
        $this->fakeStripe([$this->charge('pi_missing')]);
        app(InvoiceReconciliationService::class)->refreshStripeChecks();

        // Innen a Stripe-ot már nem szabad hívni (az admin oldal és a settle-ciklus is reconcile()-ot hív).
        $this->app->bind(StripeClient::class, fn () => throw new \LogicException('Stripe hívás a cache-elt eredmény helyett.'));
        $result = app(InvoiceReconciliationService::class)->reconcile();

        $this->assertSame('pi_missing', $result['stripe_unrecorded_charges'][0]['payment_intent']);
        $this->assertNotNull($result['stripe_checked_at']);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.reconciliation.index'))
            ->assertOk()
            ->assertSee(__('admin.reconciliation.stripe_unrecorded_charges'))
            ->assertSee('pi_missing');

        $this->assertStringContainsString('pi_missing', (new InvoiceReconciliationAlert($result))->render());
    }

    public function test_the_check_is_skipped_when_disabled(): void
    {
        config(['invoicing.reconciliation.stripe_check_enabled' => false]);
        $this->app->bind(StripeClient::class, fn () => throw new \LogicException('Stripe hívás kikapcsolt ellenőrzésnél.'));

        $result = $this->refreshChecks();

        $this->assertSame([], $result['unrecorded_charges']);
        $this->assertSame([], $result['errors']);
    }

    public function test_a_failed_refund_stays_listed_until_an_admin_reviews_it(): void
    {
        $refund = Refund::create([
            'user_id' => User::factory()->create()->id, 'stripe_payment_intent_id' => 'pi_x', 'provider' => 'stripe', 'provider_refund_id' => 're_failed_listed',
            'reason' => RefundReason::Goodwill, 'rule_code' => RefundRuleCode::DefaultGoodwillProrata, 'amount' => 900, 'currency' => 'HUF',
            'status' => 'failed', 'requested_at' => now(),
        ]);
        $service = app(InvoiceReconciliationService::class);
        $admin = User::factory()->billingAdmin()->create();

        $this->assertSame([$refund->id], $service->reconcile()['failed_refunds']->pluck('id')->all());
        $this->actingAs($admin)->get(route('admin.reconciliation.index'))->assertOk()->assertSee('re_failed_listed');

        $this->actingAs($admin)
            ->post(route('admin.reconciliation.failed-refund.review', $refund->id))
            ->assertRedirect(route('admin.reconciliation.index'));

        $this->assertSame('failed_reviewed', $refund->fresh()->status);
        $this->assertTrue($service->reconcile()['failed_refunds']->isEmpty());
    }
}
