<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoicePartialCreditNoteProvider;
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
use App\Jobs\CreatePartialCreditNoteJob;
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

class CreatePartialCreditNoteJobTest extends TestCase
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

    private function pendingCreditNote(FakeInvoiceProvider $fake, string $idempotencyKey): Invoice
    {
        $this->app->instance(InvoiceProvider::class, $fake);
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($this->billingAccount(), $idempotencyKey, $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        return $service->createPendingPartialCreditNote($invoice->fresh(), 1750, $idempotencyKey.':refund');
    }

    public function test_it_issues_a_pending_partial_credit_note(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $creditNote = $this->pendingCreditNote($fake, 'pcn-job-1');

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($this->app->make(InvoiceService::class));

        $this->assertSame(InvoiceStatus::Issued, $creditNote->fresh()->status);
        $this->assertCount(1, $fake->partialCreditNoteInvoiceIds);
        Bus::assertDispatched(ArchiveInvoicePdfJob::class);
        Bus::assertDispatched(SendInvoiceJob::class);
    }

    /**
     * Ugyanaz a minta, mint CancelInvoiceJobTest::test_the_credit_note_can_actually_be_sent()-nél -
     * a fenti tesztben a SendInvoiceJob-ot fake-eljük, itt valódi (nem fake) lefutással
     * ellenőrizzük, hogy a FakeInvoiceProvider a helyesbítő számlát is regisztrálja.
     */
    public function test_the_issued_credit_note_can_actually_be_sent(): void
    {
        Storage::fake('s3_invoices');

        $fake = new FakeInvoiceProvider;
        $creditNote = $this->pendingCreditNote($fake, 'pcn-job-6');

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($this->app->make(InvoiceService::class));

        (new SendInvoiceJob($creditNote->id, $creditNote->getConnectionName()))->handle($fake);

        $this->assertSame(InvoiceStatus::Sent, $creditNote->fresh()->status);
    }

    public function test_it_is_a_no_op_when_the_credit_note_is_already_issued(): void
    {
        Bus::fake([ArchiveInvoicePdfJob::class, SendInvoiceJob::class]);

        $fake = new FakeInvoiceProvider;
        $creditNote = $this->pendingCreditNote($fake, 'pcn-job-2');
        $service = $this->app->make(InvoiceService::class);

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($service);
        $this->assertCount(1, $fake->partialCreditNoteInvoiceIds);

        // Duplikált job-futtatás - nem szabad újra megpróbálnia kiállítani.
        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($service);

        $this->assertCount(1, $fake->partialCreditNoteInvoiceIds);
    }

    public function test_it_is_a_no_op_for_an_unknown_invoice_id(): void
    {
        $fake = new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $fake);
        $service = $this->app->make(InvoiceService::class);

        (new CreatePartialCreditNoteJob(999999, config('database.default')))->handle($service);

        $this->assertCount(0, $fake->partialCreditNoteInvoiceIds);
    }

    public function test_permanent_provider_error_marks_the_credit_note_failed_and_does_not_rethrow(): void
    {
        $failingProvider = new class implements InvoicePartialCreditNoteProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }

            public function createPartialCreditNote(string $providerInvoiceId, array $items, ?string $reference = null): ProviderInvoiceResult
            {
                throw new InvoiceProviderException('Permanens hiba.');
            }
        };

        $this->app->instance(InvoiceProvider::class, $failingProvider);
        $service = $this->app->make(InvoiceService::class);

        $account = $this->billingAccount();
        $invoice = $service->createPendingInvoice($account, 'pcn-job-4', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'pcn-job-4:refund');

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($service);

        $creditNote = $creditNote->fresh();
        $this->assertSame(InvoiceStatus::Failed, $creditNote->status);
        $this->assertSame('Permanens hiba.', $creditNote->failure_reason);
    }

    public function test_transient_provider_error_is_rethrown_so_the_queue_can_retry(): void
    {
        $flakyProvider = new class implements InvoicePartialCreditNoteProvider, InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }

            public function createPartialCreditNote(string $providerInvoiceId, array $items, ?string $reference = null): ProviderInvoiceResult
            {
                throw new InvoiceProviderUnavailableException('Timeout.');
            }
        };

        $this->app->instance(InvoiceProvider::class, $flakyProvider);
        $service = $this->app->make(InvoiceService::class);

        $account = $this->billingAccount();
        $invoice = $service->createPendingInvoice($account, 'pcn-job-5', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'pcn-job-5:refund');

        $this->expectException(InvoiceProviderUnavailableException::class);

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->handle($service);
    }

    public function test_exhausted_retries_mark_the_pending_credit_note_as_failed(): void
    {
        $creditNote = $this->pendingCreditNote(new FakeInvoiceProvider, 'pcn-job-6');

        (new CreatePartialCreditNoteJob($creditNote->id, $creditNote->getConnectionName()))->failed(new InvoiceProviderUnavailableException('Billingo 503.'));

        $creditNote = $creditNote->fresh();
        $this->assertSame(InvoiceStatus::Failed, $creditNote->status);
        $this->assertSame('Billingo 503.', $creditNote->failure_reason);
    }
}
