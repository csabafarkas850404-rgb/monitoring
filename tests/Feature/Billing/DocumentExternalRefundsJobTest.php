<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\RefundReason;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Jobs\DocumentExternalRefundsJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use App\Services\RefundPolicyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use RuntimeException;
use Stripe\Collection as StripeCollection;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Az appon kívül (Stripe Dashboard) indított visszatérítések helyesbítő
 * számlája - korábban csak egy fizetési napló-sor készült róluk.
 */
class DocumentExternalRefundsJobTest extends TestCase
{
    use RefreshDatabase;

    private function issuedInvoice(int $total = 3500): Invoice
    {
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $billingAccount = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice(
            $billingAccount,
            'stripe_invoice:in_external',
            [new InvoiceItemData('Előfizetés', 1, 'db', $total, 'gross', new TaxData('27%'))],
            InvoicePaymentMethod::Card,
            stripePaymentIntentId: 'pi_external',
        );

        return $service->issueInvoice($invoice)->fresh();
    }

    /**
     * @param  list<array{id: string, amount: int, status: string}>  $refunds
     */
    private function fakeStripeRefunds(array $refunds): void
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->refunds = Mockery::mock();
        $stripe->refunds->shouldReceive('all')->with(['charge' => 'ch_external', 'limit' => 100])->andReturn(StripeCollection::constructFrom([
            'object' => 'list',
            'has_more' => false,
            'data' => array_map(fn (array $refund) => ['object' => 'refund', 'currency' => 'huf', ...$refund], $refunds),
        ]));
        $this->app->bind(StripeClient::class, fn () => $stripe);
    }

    private function handle(): void
    {
        (new DocumentExternalRefundsJob('ch_external', 'pi_external'))->handle(app(InvoiceService::class), app(RefundPolicyResolver::class));
    }

    public function test_a_partial_dashboard_refund_gets_a_partial_credit_note_and_a_refund_record(): void
    {
        $invoice = $this->issuedInvoice();
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_dashboard', 'amount' => 1000, 'status' => 'succeeded']]);

        $this->handle();

        $refund = Refund::sole();
        $this->assertSame('re_dashboard', $refund->provider_refund_id);
        $this->assertSame(1000, $refund->amount);
        $this->assertSame(RefundReason::Support, $refund->reason);
        $this->assertSame('stripe_dashboard', $refund->metadata['source']);
        $this->assertSame(-1000, Invoice::where('idempotency_key', 'stripe_refund:re_dashboard')->sole()->total);
        Bus::assertDispatched(CreatePartialCreditNoteJob::class);
        Bus::assertNotDispatched(CancelInvoiceJob::class);
        $this->assertSame($invoice->id, $refund->invoice_id);
    }

    public function test_a_full_dashboard_refund_cancels_the_invoice(): void
    {
        $this->issuedInvoice(3500);
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_full', 'amount' => 3500, 'status' => 'succeeded']]);

        $this->handle();

        Bus::assertDispatched(CancelInvoiceJob::class);
        Bus::assertNotDispatched(CreatePartialCreditNoteJob::class);
    }

    /**
     * Az appból indított visszatérítés Refund-sort ír és maga helyesbít -
     * a job nem helyesbítheti még egyszer.
     */
    public function test_a_refund_started_by_the_app_is_not_documented_again(): void
    {
        $invoice = $this->issuedInvoice();
        Refund::create([
            'user_id' => $invoice->billingAccount->user_id,
            'invoice_id' => $invoice->id,
            'stripe_payment_intent_id' => 'pi_external',
            'provider' => 'stripe',
            'provider_refund_id' => 're_from_app',
            'reason' => RefundReason::Goodwill,
            'rule_code' => 'DEFAULT_GOODWILL_PRORATA',
            'amount' => 1000,
            'currency' => 'HUF',
            'status' => 'processed',
            'requested_at' => now(),
            'processed_at' => now(),
        ]);
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_from_app', 'amount' => 1000, 'status' => 'succeeded']]);

        $this->handle();

        $this->assertSame(1, Refund::count());
        Bus::assertNothingDispatched();
    }

    public function test_a_refund_beyond_the_already_corrected_invoice_is_recorded_and_reported_without_a_document(): void
    {
        Exceptions::fake();
        $invoice = $this->issuedInvoice(3500);
        app(InvoiceService::class)->createPendingPartialCreditNote($invoice, 3500, 'earlier-correction');
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_extra', 'amount' => 500, 'status' => 'succeeded']]);

        $this->handle();

        $this->assertSame('re_extra', Refund::sole()->provider_refund_id);
        Bus::assertNothingDispatched();
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 're_extra'));
    }

    /**
     * A kifizetéshez még nincs kiállított számla: a Refund-sor invoice_id
     * nélkül jön létre (halasztott helyesbítés), dokumentum nem indul.
     * Korábban a job ilyenkor semmit nem rögzített.
     */
    public function test_a_refund_without_an_issued_invoice_is_recorded_for_deferred_documentation(): void
    {
        $user = User::factory()->create();
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_early', 'amount' => 1000, 'status' => 'succeeded']]);

        (new DocumentExternalRefundsJob('ch_external', 'pi_external', $user->id))->handle(app(InvoiceService::class), app(RefundPolicyResolver::class));

        $refund = Refund::sole();
        $this->assertSame($user->id, $refund->user_id);
        $this->assertNull($refund->invoice_id);
        $this->assertSame('HUF', $refund->currency);
        Bus::assertNothingDispatched();
    }

    public function test_nothing_is_recorded_when_neither_invoice_nor_user_is_known(): void
    {
        Bus::fake([CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->fakeStripeRefunds([['id' => 're_orphan', 'amount' => 1000, 'status' => 'succeeded']]);

        $this->handle();

        $this->assertSame(0, Refund::count());
        Bus::assertNothingDispatched();
    }
}
