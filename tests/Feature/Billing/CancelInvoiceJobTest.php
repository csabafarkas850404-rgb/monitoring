<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceCancellationProvider;
use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\SendInvoiceJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CancelInvoiceJobTest extends TestCase
{
    use RefreshDatabase;

    private function billingAccount(): BillingAccount
    {
        return BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
            'tax_number' => '12345678-1-42',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
    }

    private function items(): array
    {
        return [new InvoiceItemData('Előfizetés', 1, 'db', 3500, 'gross', new TaxData('27%'))];
    }

    private function issuedInvoice(FakeInvoiceProvider $fake, string $idempotencyKey): Invoice
    {
        $this->app->instance(InvoiceProvider::class, $fake);
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($this->billingAccount(), $idempotencyKey, $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        return $invoice->fresh();
    }

    public function test_it_cancels_an_issued_invoice(): void
    {
        // Lásd CreateInvoiceJobTest ugyanerről - a sztornó (credit note) is
        // dispatch-eli az ArchiveInvoicePdfJob-ot és a SendInvoiceJob-ot,
        // amiket itt fake-elünk, mert ez a teszt a sztornózást ellenőrzi,
        // nem az archiválást/kiküldést.
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'cancel-job-1');

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($this->app->make(InvoiceService::class));

        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
        $this->assertCount(1, $fake->cancelledInvoiceIds);
        Bus::assertDispatched(ArchiveInvoicePdfJob::class);
        Bus::assertDispatched(SendInvoiceJob::class);
    }

    /**
     * A fenti tesztben a SendInvoiceJob-ot fake-eljük - itt egyben azt is
     * ellenőrizzük, hogy a credit note-ra ténylegesen (nem fake dispatch-csel)
     * meghívva is működik a SendInvoiceJob, azaz a FakeInvoiceProvider a
     * credit note-ot is regisztrálja (lásd cancelInvoice() docblockja).
     */
    public function test_the_credit_note_can_actually_be_sent(): void
    {
        // CancelInvoiceJob::handle() az ArchiveInvoicePdfJob-ot is
        // dispatch-eli (nem fake-elt itt, mert a lényeg a SendInvoiceJob
        // valódi lefutása) - ehhez kell egy fake storage disk.
        Storage::fake('s3_invoices');

        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'cancel-job-6');

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($this->app->make(InvoiceService::class));

        $creditNote = Invoice::on($invoice->getConnectionName())
            ->where('related_invoice_id', $invoice->id)
            ->firstOrFail();

        (new SendInvoiceJob($creditNote->id, $creditNote->getConnectionName()))->handle($fake);

        $this->assertSame(InvoiceStatus::Sent, $creditNote->fresh()->status);
    }

    public function test_it_is_a_no_op_when_the_invoice_is_already_cancelled(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'cancel-job-2');
        $service = $this->app->make(InvoiceService::class);

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);
        $this->assertCount(1, $fake->cancelledInvoiceIds);

        // Duplikált job-futtatás - nem szabad újra megpróbálnia sztornózni.
        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        $this->assertCount(1, $fake->cancelledInvoiceIds);
    }

    public function test_a_retry_adopts_the_cancellation_when_the_provider_cancelled_but_the_response_was_lost(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'cancel-job-lost');
        $service = $this->app->make(InvoiceService::class);
        $fake->loseNextCancellationResponse = true;

        try {
            $service->cancelInvoice($invoice->fresh());
            $this->fail('A válasz elvesztésekor tranziens hibát kellett volna dobnia.');
        } catch (InvoiceProviderUnavailableException) {
        }

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);

        $creditNote = $service->cancelInvoice($invoice->fresh());

        // A retry NEM sztornózza újra a providernél, hanem a meglévő sztornót veszi át.
        $this->assertCount(1, $fake->cancelledInvoiceIds);
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
        $this->assertSame(-$invoice->total, $creditNote->total);
        $this->assertStringStartsWith('fake_cn_', $creditNote->provider_invoice_id);
    }

    public function test_a_cancelled_invoice_whose_cancellation_document_is_missing_is_never_cancelled_again(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'cancel-job-missing');
        $fake->cancelInvoice($invoice->provider_invoice_id);
        $fake->hideCancellationDocuments = true;

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($this->app->make(InvoiceService::class));

        $this->assertCount(1, $fake->cancelledInvoiceIds);
        $this->assertNotNull($invoice->fresh()->cancellation_failed_at);
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_it_is_a_no_op_for_an_unknown_invoice_id(): void
    {
        $fake = new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $fake);
        $service = $this->app->make(InvoiceService::class);

        // Nem szabad hibát dobnia egy nem létező invoiceId-ra.
        (new CancelInvoiceJob(999999, config('database.default')))->handle($service);

        $this->assertCount(0, $fake->cancelledInvoiceIds);
    }

    public function test_permanent_provider_error_is_reported_and_does_not_rethrow(): void
    {
        $failingProvider = new class implements InvoiceCancellationProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }

            public function cancelInvoice(string $providerInvoiceId, ?string $reason = null): ProviderInvoiceResult
            {
                throw new InvoiceProviderException('Permanens hiba.');
            }
        };

        $this->app->instance(InvoiceProvider::class, $failingProvider);
        $service = $this->app->make(InvoiceService::class);

        $account = $this->billingAccount();
        $invoice = $service->createPendingInvoice($account, 'cancel-job-4', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $invoice = $invoice->fresh();

        // Nem szabad kivételt dobnia (a queue ne próbálja újra egy permanens hibát).
        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);

        // A számla NEM lett sztornózva, mert a provider hívás elhasalt.
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_transient_provider_error_is_rethrown_so_the_queue_can_retry(): void
    {
        $flakyProvider = new class implements InvoiceCancellationProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }

            public function cancelInvoice(string $providerInvoiceId, ?string $reason = null): ProviderInvoiceResult
            {
                throw new InvoiceProviderUnavailableException('Timeout.');
            }
        };

        $this->app->instance(InvoiceProvider::class, $flakyProvider);
        $service = $this->app->make(InvoiceService::class);

        $account = $this->billingAccount();
        $invoice = $service->createPendingInvoice($account, 'cancel-job-5', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $invoice = $invoice->fresh();

        $this->expectException(InvoiceProviderUnavailableException::class);

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($service);
    }

    /**
     * A sikertelen sztornót csak ez a két mező különbözteti meg egy soha el
     * sem indított sztornótól - lásd InvoiceReconciliationService::
     * failedCancellations().
     */
    public function test_exhausted_retries_flag_the_cancellation_as_failed_and_keep_the_invoice_issued(): void
    {
        $this->freezeSecond();
        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'cancel-job-7');

        (new CancelInvoiceJob($invoice->id, $invoice->getConnectionName()))->failed(new InvoiceProviderUnavailableException('Billingo 503.'));

        $invoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertTrue($invoice->cancellation_failed_at->equalTo(now()));
        $this->assertSame('Billingo 503.', $invoice->cancellation_failure_reason);
    }
}
