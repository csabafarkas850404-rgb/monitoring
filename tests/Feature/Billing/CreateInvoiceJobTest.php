<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreateInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Jobs\SendInvoiceJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class CreateInvoiceJobTest extends TestCase
{
    use RefreshDatabase;

    private function billingAccount(): BillingAccount
    {
        $user = User::factory()->create();

        return BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'tax_number' => '12345678-1-42',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
    }

    private function items(): array
    {
        return [new InvoiceItemData('Előfizetés', 1, 'db', 3500, 'gross', new TaxData('27%'))];
    }

    public function test_it_issues_a_pending_invoice(): void
    {
        // Az ArchiveInvoicePdfJob-ot és a SendInvoiceJob-ot fake-eljük - ez a
        // teszt a kiállítást ellenőrzi, nem az archiválást/kiküldést (azoknak
        // külön tesztjük van), és sync queue mellett a dispatch() valódi S3/
        // email hívást indítana Storage::fake() nélkül.
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $fake);

        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'job-1', $this->items(), InvoicePaymentMethod::Card);

        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);

        Bus::assertDispatched(
            ArchiveInvoicePdfJob::class,
            fn (ArchiveInvoicePdfJob $job) => $job->invoiceId === $invoice->id
                && $job->dbConnection === $invoice->getConnectionName(),
        );

        Bus::assertDispatched(
            SendInvoiceJob::class,
            fn (SendInvoiceJob $job) => $job->invoiceId === $invoice->id
                && $job->dbConnection === $invoice->getConnectionName(),
        );
    }

    public function test_it_is_a_no_op_when_the_invoice_is_no_longer_pending(): void
    {
        $fake = new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $fake);

        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'job-2', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        // Duplikált job-futtatás szimulálása (pl. queue retry egy már sikeresen
        // feldolgozott üzeneten) - nem szabad, hogy másodszor is meghívja a providert.
        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        $this->assertCount(1, $fake->createdInvoices);
    }

    public function test_permanent_provider_error_marks_the_invoice_as_failed_without_rethrowing(): void
    {
        $failingProvider = new class implements InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new InvoiceProviderException('Permanens hiba: érvénytelen adat.');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new InvoiceProviderException('n/a');
            }
        };
        $this->app->instance(InvoiceProvider::class, $failingProvider);

        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'job-3', $this->items(), InvoicePaymentMethod::Card);

        // A jobnak NEM szabad tovább dobnia a kivételt (a queue ne próbálja
        // újra egy permanens hibát) - ehelyett "failed" állapotba teszi az Invoice-t.
        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        $freshInvoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Failed, $freshInvoice->status);
        $this->assertNotNull($freshInvoice->failure_reason);
    }

    public function test_transient_provider_error_is_rethrown_so_the_queue_can_retry(): void
    {
        $flakyProvider = new class implements InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new InvoiceProviderUnavailableException('Timeout a providernél.');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new InvoiceProviderUnavailableException('n/a');
            }
        };
        $this->app->instance(InvoiceProvider::class, $flakyProvider);

        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'job-4', $this->items(), InvoicePaymentMethod::Card);

        $this->expectException(InvoiceProviderUnavailableException::class);

        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        // Tranziens hiba esetén az Invoice marad "pending" (a queue majd újrapróbálja) -
        // ez az assertion csak akkor futna le, ha az expectException valamiért nem
        // dobna kivételt, de itt inkább a fenti expectException a lényegi ellenőrzés.
    }

    /**
     * A queue a tries kimerülése után hívja a failed()-et - enélkül egy
     * tartósan elérhetetlen Billingo mellett a számla örökre "pending"
     * maradna, és az InvoiceReconciliationService / a napi összesítő sem
     * jelezné kézi teendőként.
     */
    public function test_exhausted_retries_mark_a_still_pending_invoice_as_failed(): void
    {
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $invoice = $this->app->make(InvoiceService::class)
            ->createPendingInvoice($this->billingAccount(), 'job-5', $this->items(), InvoicePaymentMethod::Card);

        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->failed(new InvoiceProviderUnavailableException('Billingo 503.'));

        $freshInvoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Failed, $freshInvoice->status);
        $this->assertSame('Billingo 503.', $freshInvoice->failure_reason);
    }

    public function test_exhausted_retries_do_not_overwrite_an_invoice_issued_in_the_meantime(): void
    {
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'job-6', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->failed(new InvoiceProviderUnavailableException('Billingo 503.'));

        $freshInvoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Issued, $freshInvoice->status);
        $this->assertNull($freshInvoice->failure_reason);
    }

    /**
     * A kifizetést a számla kiállítása előtt visszautalták (a Refund-sor
     * invoice_id nélkül várt): a kiállítás után a helyesbítés elindul, de
     * csak egyszer.
     */
    public function test_issuing_the_invoice_documents_a_refund_made_before_it(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class, CreatePartialCreditNoteJob::class, CancelInvoiceJob::class]);
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        $service = $this->app->make(InvoiceService::class);
        $account = $this->billingAccount();
        $invoice = $service->createPendingInvoice($account, 'job-deferred-refund', $this->items(), InvoicePaymentMethod::Card, stripePaymentIntentId: 'pi_deferred');
        $refund = Refund::create([
            'user_id' => $account->user_id,
            'stripe_payment_intent_id' => 'pi_deferred',
            'provider' => 'stripe',
            'provider_refund_id' => 're_deferred',
            'reason' => RefundReason::Support,
            'rule_code' => RefundRuleCode::AdminDiscretionary,
            'amount' => 1000,
            'currency' => 'HUF',
            'status' => 'processed',
            'requested_at' => now(),
            'processed_at' => now(),
        ]);

        $this->assertSame(0, $service->documentDeferredRefunds($invoice));

        (new CreateInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        $this->assertSame($invoice->id, $refund->fresh()->invoice_id);
        $this->assertSame(-1000, Invoice::where('idempotency_key', 'stripe_refund:re_deferred')->sole()->total);
        Bus::assertDispatchedTimes(CreatePartialCreditNoteJob::class, 1);
        $this->assertSame(0, $service->documentDeferredRefunds($invoice->fresh()));
    }
}
