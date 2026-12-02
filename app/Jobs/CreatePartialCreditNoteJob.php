<?php

namespace App\Jobs;

use App\Jobs\Concerns\IssuesPendingInvoice;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * A RÉSZLEGES helyesbítő (credit note) számla tényleges kiállítása a
 * providernél - lásd InvoiceService::createPendingPartialCreditNote()
 * docblockja a két-fázisú indoklásért. Ugyanaz a szerepe, mint
 * CreateInvoiceJob-nak az eredeti számla kiállításánál: ez hívja az
 * InvoicePartialCreditNoteProvider contractot, SOHA nem közvetlenül a
 * Billingo (vagy bármely más provider) API-t, és a providernél fellépő
 * átmeneti hibák automatikusan újrapróbálásra kerülnek.
 */
class CreatePartialCreditNoteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, IssuesPendingInvoice, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  int  $invoiceId  a MÁR LÉTEZŐ, "pending" credit-note Invoice ID-ja
     *                          (createPendingPartialCreditNote() hozza létre)
     * @param  string  $dbConnection  lásd CreateInvoiceJob docblockja
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    /**
     * Ugyanaz a backoff, mint CreateInvoiceJob-nál.
     */
    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(InvoiceService $invoiceService): void
    {
        $this->issuePendingInvoice(fn (Invoice $creditNote): Invoice => $invoiceService->issuePartialCreditNote($creditNote));
    }
}
