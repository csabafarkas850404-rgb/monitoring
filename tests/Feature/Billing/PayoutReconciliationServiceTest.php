<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\PayoutReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Stripe\BalanceTransaction;
use Stripe\Collection as StripeCollection;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Payout;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * buildReport()-ot közvetlenül, Stripe::constructFrom()-mal kézzel
 * összeállított Payout/BalanceTransaction objektumokkal teszteli - valódi
 * Stripe API hívás nélkül (lásd App\Services\PayoutReconciliationService
 * docblockja arról, miért van a Stripe-hívás és az egyeztetési logika két
 * külön metódusban).
 */
class PayoutReconciliationServiceTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $overrides = []): Invoice
    {
        $billingAccount = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);

        return Invoice::create(array_merge([
            'billing_account_id' => $billingAccount->id,
            'idempotency_key' => 'payout-reconcile-test-'.uniqid(),
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Issued,
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 10000,
        ], $overrides));
    }

    private function payout(int $amount): Payout
    {
        return Payout::constructFrom([
            'id' => 'po_test_1',
            'object' => 'payout',
            'amount' => $amount,
            'currency' => 'huf',
            'arrival_date' => 1700000000,
            'created' => 1699990000,
            'status' => 'paid',
            'method' => 'standard',
            'automatic' => true,
        ]);
    }

    private function chargeBalanceTransaction(string $id, string $paymentIntentId, int $amount, int $fee): BalanceTransaction
    {
        return BalanceTransaction::constructFrom([
            'id' => $id,
            'object' => 'balance_transaction',
            'amount' => $amount,
            'fee' => $fee,
            'net' => $amount - $fee,
            'currency' => 'huf',
            'created' => 1699990000,
            'description' => 'Test charge',
            'type' => 'charge',
            'source' => [
                'id' => 'ch_'.$id,
                'object' => 'charge',
                'payment_intent' => $paymentIntentId,
            ],
        ]);
    }

    private function feeBalanceTransaction(string $id, int $fee): BalanceTransaction
    {
        return BalanceTransaction::constructFrom([
            'id' => $id,
            'object' => 'balance_transaction',
            'amount' => 0,
            'fee' => $fee,
            'net' => -$fee,
            'currency' => 'huf',
            'created' => 1699990000,
            'description' => 'Stripe fee',
            'type' => 'stripe_fee',
            'source' => null,
        ]);
    }

    public function test_build_report_matches_transactions_to_local_invoices(): void
    {
        $invoice = $this->invoice(['stripe_payment_intent_id' => 'pi_matched']);

        $transactions = collect([
            $this->chargeBalanceTransaction('txn_1', 'pi_matched', 10000, 300),
            $this->chargeBalanceTransaction('txn_2', 'pi_orphan', 5000, 150),
        ]);

        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(14550), $transactions);

        $this->assertSame(15000, $report['totals']['gross']);
        $this->assertSame(450, $report['totals']['fee']);
        $this->assertSame(14550, $report['totals']['net']);
        $this->assertTrue($report['net_matches_payout']);
        $this->assertSame(1, $report['unmatched_count']);

        $matchedRow = collect($report['rows'])->firstWhere('payment_intent_id', 'pi_matched');
        $this->assertSame($invoice->id, $matchedRow['invoice']->id);

        $unmatchedRow = collect($report['rows'])->firstWhere('payment_intent_id', 'pi_orphan');
        $this->assertNull($unmatchedRow['invoice']);
    }

    public function test_build_report_flags_a_net_amount_mismatch_against_the_payout(): void
    {
        $transactions = collect([
            $this->chargeBalanceTransaction('txn_1', 'pi_1', 10000, 300),
        ]);

        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(999999), $transactions);

        $this->assertFalse($report['net_matches_payout']);
    }

    public function test_build_report_does_not_flag_fee_only_transactions_as_unmatched(): void
    {
        $transactions = collect([
            $this->feeBalanceTransaction('txn_fee', 500),
        ]);

        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(-500), $transactions);

        $this->assertSame(0, $report['unmatched_count']);
        $this->assertNull($report['rows'][0]['payment_intent_id']);
        $this->assertNull($report['rows'][0]['invoice']);
    }

    public function test_build_report_counts_a_refund_without_local_invoice_as_unmatched(): void
    {
        $refund = BalanceTransaction::constructFrom([
            'id' => 'txn_refund',
            'object' => 'balance_transaction',
            'amount' => -2000,
            'fee' => 0,
            'net' => -2000,
            'currency' => 'huf',
            'created' => 1699990000,
            'description' => 'Refund',
            'type' => 'refund',
            'source' => ['id' => 're_1', 'object' => 'refund', 'payment_intent' => 'pi_refunded'],
        ]);

        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(-2000), collect([$refund]));

        $this->assertSame('pi_refunded', $report['rows'][0]['payment_intent_id']);
        $this->assertSame(1, $report['unmatched_count']);
        $this->assertTrue($report['net_matches_payout']);
    }

    public function test_build_report_reads_the_payment_intent_from_an_expanded_object_and_upper_cases_the_currency(): void
    {
        $transaction = BalanceTransaction::constructFrom([
            'id' => 'txn_1',
            'object' => 'balance_transaction',
            'amount' => 1000,
            'fee' => 0,
            'net' => 1000,
            'currency' => 'huf',
            'created' => 1699990000,
            'description' => null,
            'type' => 'charge',
            'source' => ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => ['id' => 'pi_expanded', 'object' => 'payment_intent']],
        ]);

        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(1000), collect([$transaction]));

        $this->assertSame('pi_expanded', $report['rows'][0]['payment_intent_id']);
        $this->assertSame('HUF', $report['rows'][0]['currency']);
    }

    public function test_build_report_of_an_empty_payout_has_zero_totals(): void
    {
        $report = app(PayoutReconciliationService::class)->buildReport($this->payout(0), collect());

        $this->assertSame([], $report['rows']);
        $this->assertSame(['gross' => 0, 'fee' => 0, 'net' => 0], $report['totals']);
        $this->assertSame(0, $report['unmatched_count']);
        $this->assertTrue($report['net_matches_payout']);
    }

    public function test_list_payouts_passes_the_cursor_and_returns_the_page(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('all')->once()
            ->with(['limit' => 10, 'starting_after' => 'po_prev'])
            ->andReturn(StripeCollection::constructFrom(['object' => 'list', 'data' => [['id' => 'po_a', 'object' => 'payout']], 'has_more' => true]));

        $result = app(PayoutReconciliationService::class)->listPayouts('po_prev', 10);

        $this->assertTrue($result['has_more']);
        $this->assertCount(1, $result['data']);
        $this->assertSame('po_a', $result['data'][0]->id);
    }

    public function test_reconcile_payout_fetches_the_payout_and_its_balance_transactions(): void
    {
        $this->invoice(['stripe_payment_intent_id' => 'pi_matched']);
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->once()->with('po_test_1')->andReturn($this->payout(9700));
        $stripe->balanceTransactions->shouldReceive('all')->once()
            ->with(['payout' => 'po_test_1', 'limit' => 100, 'expand' => ['data.source']])
            ->andReturn($this->pagedTransactions([$this->chargeBalanceTransaction('txn_1', 'pi_matched', 10000, 300)]));

        $report = app(PayoutReconciliationService::class)->reconcilePayout('po_test_1');

        $this->assertSame(9700, $report['totals']['net']);
        $this->assertTrue($report['net_matches_payout']);
        $this->assertSame(0, $report['unmatched_count']);
    }

    public function test_reconcile_payout_caps_the_number_of_transactions(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andReturn($this->payout(0));
        $many = [];
        for ($i = 0; $i < 1005; $i++) {
            $many[] = $this->feeBalanceTransaction('txn_'.$i, 1);
        }
        $stripe->balanceTransactions->shouldReceive('all')->andReturn($this->pagedTransactions($many));

        $report = app(PayoutReconciliationService::class)->reconcilePayout('po_test_1');

        $this->assertCount(1000, $report['rows']);
    }

    public function test_reconcile_payout_lets_stripe_errors_propagate(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andThrow(InvalidRequestException::factory('No such payout'));

        $this->expectException(InvalidRequestException::class);

        app(PayoutReconciliationService::class)->reconcilePayout('po_missing');
    }

    public function test_reconcile_payout_lets_a_balance_transaction_api_failure_propagate(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andReturn($this->payout(0));
        $stripe->balanceTransactions->shouldReceive('all')->andThrow(ApiConnectionException::factory('network down'));

        $this->expectException(ApiConnectionException::class);

        app(PayoutReconciliationService::class)->reconcilePayout('po_test_1');
    }

    /**
     * @param  list<BalanceTransaction>  $transactions
     */
    private function pagedTransactions(array $transactions): object
    {
        $page = Mockery::mock();
        $page->shouldReceive('autoPagingIterator')->andReturnUsing(function () use ($transactions) {
            yield from $transactions;
        });

        return $page;
    }

    private function fakeStripe(): object
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->payouts = Mockery::mock();
        $stripe->balanceTransactions = Mockery::mock();
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }
}
