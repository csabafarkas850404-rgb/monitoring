<?php

namespace App\Services;

use App\Contracts\InvoiceCancellationProvider;
use App\Contracts\InvoicePartialCreditNoteProvider;
use App\Contracts\InvoicePdfProvider;
use App\Contracts\InvoiceProvider;
use App\Contracts\InvoiceRecoveryProvider;
use App\Contracts\InvoiceSendingProvider;
use App\DTOs\BillingCustomerData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\ProviderInvoiceResult;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * In-memory fake provider - valódi API hívás nélkül teszteli az
 * InvoiceService-t és a köré épülő logikát (queue job, webhook wiring stb.).
 *
 * Használat tesztben:
 *
 *   $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider());
 */
class FakeInvoiceProvider implements InvoiceCancellationProvider, InvoicePartialCreditNoteProvider, InvoicePdfProvider, InvoiceProvider, InvoiceRecoveryProvider, InvoiceSendingProvider
{
    /** @var array<string, array{data: CreateInvoiceData, status: string, reference?: string|null, customer_ref?: string|null, cancels?: string}> */
    public array $createdInvoices = [];

    /** @var array<string, string> ügyfél-hivatkozás => név (lásd ensureCustomer()) */
    public array $customers = [];

    /**
     * A következő kiállítás létrejön, de a válasza "elvész" (tranziens hiba,
     * mint egy timeout a Billingo-hívás után) - lásd InvoiceRecoveryProvider.
     */
    public bool $loseNextResponse = false;

    /** @var string[] */
    public array $cancelledInvoiceIds = [];

    /** @var string[] */
    public array $partialCreditNoteInvoiceIds = [];

    /** @var array<string, string[]> */
    public array $sentInvoices = [];

    /**
     * A következő sztornó létrejön a providernél, de a válasza "elvész"
     * (tranziens hiba) - lásd InvoiceRecoveryProvider::findCancellationDocument().
     */
    public bool $loseNextCancellationResponse = false;

    /**
     * A sztornózott számla sztornó-dokumentuma "eltűnik" (sztornózva van, de
     * nem található) - a kézi rendezést igénylő eset.
     */
    public bool $hideCancellationDocuments = false;

    public bool $shouldFail = false;

    /**
     * A kiállított számla providernél szereplő végösszege, ha eltérne a
     * tételekétől (pl. kerekítés) - lásd InvoiceReconciliationService::amountMismatches().
     */
    public ?int $grossTotalOverride = null;

    public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
    {
        if ($this->shouldFail) {
            throw new InvoiceProviderException('FakeInvoiceProvider: szimulált hiba.');
        }

        $providerInvoiceId = 'fake_'.Str::random(10);
        $customerRef = $this->ensureCustomer($data->customer);

        $this->createdInvoices[$providerInvoiceId] = [
            'data' => $data,
            'status' => 'issued',
            'reference' => $data->idempotencyKey,
            'customer_ref' => $customerRef,
        ];

        $this->loseResponseIfRequested();

        return new ProviderInvoiceResult(
            providerInvoiceId: $providerInvoiceId,
            invoiceNumber: 'FAKE-'.strtoupper(Str::random(6)),
            providerStatus: 'issued',
            publicUrl: "https://fake-invoice-provider.test/{$providerInvoiceId}",
            providerCustomerRef: $customerRef,
            grossTotal: $this->grossTotalOverride ?? $this->grossTotal($data),
        );
    }

    /**
     * A tételek bruttó összege, ahogy a valódi provider is visszaadja (lásd
     * ProviderInvoiceResult::$grossTotal).
     */
    private function grossTotal(CreateInvoiceData $data): int
    {
        return (int) array_sum(array_map(
            fn ($item): int => $item->unitPriceType === 'gross'
                ? (int) round($item->quantity * $item->unitPrice)
                : (int) round($item->quantity * $item->unitPrice * (1 + ((float) rtrim($item->tax->rate, '%')) / 100)),
            $data->items,
        ));
    }

    public function ensureCustomer(BillingCustomerData $customer): string
    {
        if ($customer->knownProviderCustomerRef !== null) {
            return $customer->knownProviderCustomerRef;
        }

        $customerRef = 'fake_customer_'.Str::random(6);
        $this->customers[$customerRef] = $customer->name;

        return $customerRef;
    }

    public function findDocumentByReference(string $customerRef, string $reference, DateTimeInterface $since): ?ProviderInvoiceResult
    {
        foreach ($this->createdInvoices as $providerInvoiceId => $document) {
            if (($document['reference'] ?? null) === $reference && ($document['customer_ref'] ?? null) === $customerRef) {
                return new ProviderInvoiceResult(
                    providerInvoiceId: $providerInvoiceId,
                    invoiceNumber: 'FAKE-'.strtoupper(substr($providerInvoiceId, 5, 6)),
                    providerStatus: $document['status'],
                    providerCustomerRef: $customerRef,
                );
            }
        }

        return null;
    }

    private function loseResponseIfRequested(): void
    {
        if ($this->loseNextResponse) {
            $this->loseNextResponse = false;

            throw new InvoiceProviderUnavailableException('FakeInvoiceProvider: a dokumentum létrejött, de a válasz elveszett.');
        }
    }

    public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
    {
        if (! isset($this->createdInvoices[$providerInvoiceId])) {
            throw new InvoiceNotFoundException("Fake invoice not found: {$providerInvoiceId}");
        }

        return new ProviderInvoiceResult(
            providerInvoiceId: $providerInvoiceId,
            invoiceNumber: 'FAKE-'.strtoupper(substr($providerInvoiceId, 5, 6)),
            providerStatus: $this->createdInvoices[$providerInvoiceId]['status'],
        );
    }

    public function cancelInvoice(string $providerInvoiceId, ?string $reason = null): ProviderInvoiceResult
    {
        if (! isset($this->createdInvoices[$providerInvoiceId])) {
            throw new InvoiceNotFoundException("Fake invoice not found: {$providerInvoiceId}");
        }

        $this->createdInvoices[$providerInvoiceId]['status'] = 'cancelled';
        $this->cancelledInvoiceIds[] = $providerInvoiceId;

        $creditNoteId = 'fake_cn_'.Str::random(10);

        // A credit note-ot is regisztráljuk (a $providerInvoiceId-vel
        // szimmetrikusan) - enélkül minden rá irányuló további művelet
        // (downloadPdf(), sendInvoice()) InvoiceNotFoundException-t dobna,
        // holott a valós Billingo-nál a credit note ugyanúgy egy létező,
        // lekérdezhető dokumentum.
        $this->createdInvoices[$creditNoteId] = [
            'data' => $this->createdInvoices[$providerInvoiceId]['data'],
            'status' => 'issued',
            'cancels' => $providerInvoiceId,
        ];

        if ($this->loseNextCancellationResponse) {
            $this->loseNextCancellationResponse = false;

            throw new InvoiceProviderUnavailableException('FakeInvoiceProvider: a sztornó létrejött, de a válasz elveszett.');
        }

        return new ProviderInvoiceResult(
            providerInvoiceId: $creditNoteId,
            invoiceNumber: 'FAKE-CN-'.strtoupper(Str::random(6)),
            providerStatus: 'issued',
        );
    }

    public function findCancellationDocument(string $providerInvoiceId, ?string $customerRef, DateTimeInterface $since): ?ProviderInvoiceResult
    {
        if (($this->createdInvoices[$providerInvoiceId]['status'] ?? null) !== 'cancelled') {
            return null;
        }

        foreach ($this->createdInvoices as $creditNoteId => $document) {
            if (! $this->hideCancellationDocuments && ($document['cancels'] ?? null) === $providerInvoiceId) {
                return new ProviderInvoiceResult(
                    providerInvoiceId: $creditNoteId,
                    invoiceNumber: 'FAKE-CN-'.strtoupper(substr($creditNoteId, 8, 6)),
                    providerStatus: 'issued',
                );
            }
        }

        throw new InvoiceProviderException('FakeInvoiceProvider: a sztornózott számla sztornó-dokumentuma nem található.');
    }

    public function createPartialCreditNote(string $providerInvoiceId, array $items, ?string $reference = null): ProviderInvoiceResult
    {
        if (! isset($this->createdInvoices[$providerInvoiceId])) {
            throw new InvoiceNotFoundException("Fake invoice not found: {$providerInvoiceId}");
        }

        $this->partialCreditNoteInvoiceIds[] = $providerInvoiceId;

        $creditNoteId = 'fake_pcn_'.Str::random(10);

        // Lásd cancelInvoice() docblockja ugyanerről - a részleges credit
        // note-ot is regisztráljuk, hogy rá is működjön a downloadPdf()/sendInvoice().
        $this->createdInvoices[$creditNoteId] = [
            'data' => $this->createdInvoices[$providerInvoiceId]['data'],
            'status' => 'issued',
            'reference' => $reference,
            'customer_ref' => $this->createdInvoices[$providerInvoiceId]['customer_ref'] ?? null,
        ];

        $this->loseResponseIfRequested();

        return new ProviderInvoiceResult(
            providerInvoiceId: $creditNoteId,
            invoiceNumber: 'FAKE-PCN-'.strtoupper(Str::random(6)),
            providerStatus: 'issued',
        );
    }

    public function downloadPdf(string $providerInvoiceId): string
    {
        if (! isset($this->createdInvoices[$providerInvoiceId])) {
            throw new InvoiceNotFoundException("Fake invoice not found: {$providerInvoiceId}");
        }

        return "%PDF-1.4 fake pdf content for {$providerInvoiceId}";
    }

    public function getPublicUrl(string $providerInvoiceId): ?string
    {
        return "https://fake-invoice-provider.test/{$providerInvoiceId}";
    }

    public function sendInvoice(string $providerInvoiceId, array $recipientEmails = []): void
    {
        if (! isset($this->createdInvoices[$providerInvoiceId])) {
            throw new InvoiceNotFoundException("Fake invoice not found: {$providerInvoiceId}");
        }

        $this->sentInvoices[$providerInvoiceId] = $recipientEmails;
    }
}
