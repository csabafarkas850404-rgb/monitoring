<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceProvider;
use App\Contracts\InvoiceSendingProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Jobs\SendInvoiceJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendInvoiceJobTest extends TestCase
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

    public function test_it_sends_the_invoice_and_marks_it_as_sent(): void
    {
        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'send-1');

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($fake);

        $freshInvoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Sent, $freshInvoice->status);
        $this->assertArrayHasKey($freshInvoice->provider_invoice_id, $fake->sentInvoices);
    }

    /**
     * Kifejezett címzett nélkül a küldéskori számlázási e-mail kapja a számlát,
     * nem a provider-ügyfélnél az első számlakor eltárolt (azóta esetleg
     * megváltozott) cím.
     */
    public function test_it_sends_the_invoice_to_the_current_billing_email_by_default(): void
    {
        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'send-current-billing-email');
        $invoice->billingAccount->update(['email' => 'uj-szamla@example.com']);

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($fake);

        $this->assertSame(['uj-szamla@example.com'], $fake->sentInvoices[$invoice->provider_invoice_id]);
    }

    public function test_it_sends_the_invoice_to_the_account_email_without_a_billing_email(): void
    {
        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'send-account-email');
        $invoice->billingAccount->user->forceFill(['email' => 'fiok@example.com'])->save();

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($fake);

        $this->assertSame(['fiok@example.com'], $fake->sentInvoices[$invoice->provider_invoice_id]);
    }

    public function test_it_passes_the_recipient_emails_to_the_provider(): void
    {
        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'send-2');

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName(), ['ugyfel@example.com']))->handle($fake);

        $this->assertSame(['ugyfel@example.com'], $fake->sentInvoices[$invoice->fresh()->provider_invoice_id]);
    }

    public function test_it_is_a_no_op_when_already_sent(): void
    {
        $fake = new FakeInvoiceProvider;
        $invoice = $this->issuedInvoice($fake, 'send-3');
        $invoice->update(['status' => InvoiceStatus::Sent]);

        // Ha másodszor is ténylegesen elküldené, a provider egy dobó
        // implementációval most hibázna - itt épp azt ellenőrizzük, hogy ez
        // NEM történik meg (idempotens no-op a már "sent" státusz miatt).
        $throwingProvider = new class implements InvoiceProvider, InvoiceSendingProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
            {
                throw new \RuntimeException('nem kellene hívni - a job idempotens no-op-nak kellene lennie');
            }
        };

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($throwingProvider);

        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status);
    }

    public function test_it_is_a_no_op_when_the_provider_does_not_support_sending(): void
    {
        $providerWithoutSendingSupport = new class implements InvoiceProvider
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

        $invoice = $this->issuedInvoice($providerWithoutSendingSupport, 'send-4');

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($providerWithoutSendingSupport);

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_it_is_a_no_op_for_an_unknown_invoice_id(): void
    {
        $fake = new FakeInvoiceProvider;

        // Nem szabad hibát dobnia egy nem létező invoiceId-ra.
        (new SendInvoiceJob(999999, config('database.default')))->handle($fake);

        $this->addToAssertionCount(1);
    }

    public function test_not_found_on_the_provider_does_not_rethrow(): void
    {
        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'send-5');

        $notFoundProvider = new class implements InvoiceProvider, InvoiceSendingProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
            {
                throw new InvoiceNotFoundException('A dokumentum már nem létezik a providernél.');
            }
        };

        // Nem szabad kivételt dobnia (a queue ne próbálja újra).
        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($notFoundProvider);

        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_transient_provider_error_is_rethrown_so_the_queue_can_retry(): void
    {
        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'send-6');

        $flakyProvider = new class implements InvoiceProvider, InvoiceSendingProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
            {
                throw new InvoiceProviderUnavailableException('Timeout a providernél.');
            }
        };

        $this->expectException(InvoiceProviderUnavailableException::class);

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($flakyProvider);
    }

    public function test_permanent_provider_error_flags_the_sending_as_failed_without_rethrowing(): void
    {
        $this->freezeSecond();
        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'send-7');

        $rejectingProvider = new class implements InvoiceProvider, InvoiceSendingProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                throw new \RuntimeException('nem kellene hívni');
            }

            public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
            {
                throw new InvoiceProviderException('Érvénytelen címzett.');
            }
        };

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->handle($rejectingProvider);

        $invoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertTrue($invoice->send_failed_at->equalTo(now()));
        $this->assertSame('Érvénytelen címzett.', $invoice->send_failure_reason);
    }

    public function test_exhausted_retries_flag_the_sending_as_failed(): void
    {
        $this->freezeSecond();
        $invoice = $this->issuedInvoice(new FakeInvoiceProvider, 'send-8');

        (new SendInvoiceJob($invoice->id, $invoice->getConnectionName()))->failed(new InvoiceProviderUnavailableException('Billingo 503.'));

        $invoice = $invoice->fresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertTrue($invoice->send_failed_at->equalTo(now()));
        $this->assertSame('Billingo 503.', $invoice->send_failure_reason);
    }
}
