<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoicePdfProvider;
use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveInvoicePdfJobTest extends TestCase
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

    private function issuedInvoice(InvoiceProvider $provider, string $idempotencyKey): Invoice
    {
        $this->app->instance(InvoiceProvider::class, $provider);
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($this->billingAccount(), $idempotencyKey, $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        return $invoice->fresh();
    }

    public function test_it_downloads_and_archives_the_pdf(): void
    {
        Storage::fake('s3_invoices');

        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'archive-1');

        (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($this->app->make(InvoiceProvider::class));

        $freshInvoice = $invoice->fresh();
        $this->assertNotNull($freshInvoice->pdf_path);
        Storage::disk('s3_invoices')->assertExists($freshInvoice->pdf_path);
        $this->assertStringContainsString(
            $freshInvoice->provider_invoice_id,
            Storage::disk('s3_invoices')->get($freshInvoice->pdf_path),
        );
    }

    public function test_it_is_a_no_op_when_already_archived(): void
    {
        Storage::fake('s3_invoices');

        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'archive-2');
        $invoice->update(['pdf_path' => 'invoices/already-archived.pdf']);

        // Ha másodszor is ténylegesen letöltené/felülírná, a provider egy
        // dobó implementációval most hibázna - itt épp azt ellenőrizzük,
        // hogy ez NEM történik meg (idempotens no-op a már beállított
        // pdf_path miatt).
        $throwingProvider = new class implements InvoicePdfProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function downloadPdf(string $providerInvoiceId): string
            {
                throw new \RuntimeException('nem kellene hívni - a job idempotens no-op-nak kellene lennie');
            }

            public function getPublicUrl(string $providerInvoiceId): ?string
            {
                throw new \RuntimeException('nem kellene hívni');
            }
        };

        (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($throwingProvider);

        $this->assertSame('invoices/already-archived.pdf', $invoice->fresh()->pdf_path);
    }

    public function test_it_is_a_no_op_when_the_provider_does_not_support_pdf_downloads(): void
    {
        Storage::fake('s3_invoices');

        $providerWithoutPdfSupport = new class implements InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }
        };

        $invoice = $this->issuedInvoice($providerWithoutPdfSupport, 'archive-3');

        (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($providerWithoutPdfSupport);

        $this->assertNull($invoice->fresh()->pdf_path);
        Storage::disk('s3_invoices')->assertDirectoryEmpty('invoices');
    }

    public function test_it_is_a_no_op_for_an_unknown_invoice_id(): void
    {
        $fake = new FakeInvoiceProvider;

        // Nem szabad hibát dobnia egy nem létező invoiceId-ra.
        (new ArchiveInvoicePdfJob(999999, config('database.default')))->handle($fake);

        $this->addToAssertionCount(1);
    }

    public function test_not_found_on_the_provider_does_not_rethrow(): void
    {
        Storage::fake('s3_invoices');

        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'archive-4');

        $notFoundProvider = new class implements InvoicePdfProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function downloadPdf(string $providerInvoiceId): string
            {
                throw new InvoiceNotFoundException('A dokumentum már nem létezik a providernél.');
            }

            public function getPublicUrl(string $providerInvoiceId): ?string
            {
                return null;
            }
        };

        // Nem szabad kivételt dobnia (a queue ne próbálja újra).
        (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($notFoundProvider);

        $this->assertNull($invoice->fresh()->pdf_path);
    }

    public function test_transient_provider_error_is_rethrown_so_the_queue_can_retry(): void
    {
        Storage::fake('s3_invoices');

        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'archive-5');

        $flakyProvider = new class implements InvoicePdfProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function downloadPdf(string $providerInvoiceId): string
            {
                throw new InvoiceProviderUnavailableException('Timeout a providernél.');
            }

            public function getPublicUrl(string $providerInvoiceId): ?string
            {
                return null;
            }
        };

        $this->expectException(InvoiceProviderUnavailableException::class);

        (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($flakyProvider);
    }

    /**
     * Pl. a Billingo "Document PDF has not generated yet." JSON válasza a
     * kiállítás utáni másodpercekben - nem kerülhet "kész" PDF-ként az
     * archívumba.
     */
    public function test_a_non_pdf_response_is_not_archived_and_is_retried(): void
    {
        Storage::fake('s3_invoices');

        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'archive-6');

        $notReadyProvider = new class implements InvoicePdfProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function downloadPdf(string $providerInvoiceId): string
            {
                return '{"error":{"message":"Document PDF has not generated yet."}}';
            }

            public function getPublicUrl(string $providerInvoiceId): ?string
            {
                return null;
            }
        };

        try {
            (new ArchiveInvoicePdfJob($invoice->id, $invoice->getConnectionName()))->handle($notReadyProvider);
            $this->fail('A job-nak kivételt kellett volna dobnia, hogy a queue újrapróbálja.');
        } catch (\RuntimeException) {
            // várt - a queue a backoff() szerint újrapróbálja
        }

        $this->assertNull($invoice->fresh()->pdf_path);
        $this->assertSame([], Storage::disk('s3_invoices')->allFiles());
    }
}
