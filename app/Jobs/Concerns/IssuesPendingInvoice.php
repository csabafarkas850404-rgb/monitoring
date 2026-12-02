<?php

namespace App\Jobs\Concerns;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\SendInvoiceJob;
use App\Models\Invoice;
use Closure;
use Throwable;

/**
 * A pending állapotú számla-sorból bizonylatot kiállító jobok közös váza
 * (App\Jobs\CreateInvoiceJob: számla, App\Jobs\CreatePartialCreditNoteJob:
 * részleges helyesbítés) - a kettő csak a tényleges kiállító hívásban tér
 * el, a többi szó szerint azonos volt:
 *
 * - idempotens: ha a sor már nem pending (egy korábbi próbálkozás sikerrel
 *   járt) vagy törölték, no-op;
 * - siker után a PDF-archiválás és a kiküldés KÜLÖN jobban fut (egy
 *   lassú/sikertelen archiválás vagy email ne dobja "failed"-be a már
 *   kiállított bizonylatot);
 * - tranziens provider-hiba (InvoiceProviderUnavailableException):
 *   továbbdobjuk, a queue a backoff() szerint újrapróbálja;
 * - permanens provider-hiba (pl. validáció a Billingónál): a SAJÁT sort
 *   "failed"-re állítjuk (újrapróbálás ugyanazokkal az adatokkal nem
 *   segítene), és jelentjük;
 * - minden próbálkozás kimerült: failed() - a még pending sor "failed" lesz.
 *
 * A használó jobnak $invoiceId és $dbConnection tulajdonsága van.
 */
trait IssuesPendingInvoice
{
    /**
     * @param  Closure(Invoice): Invoice  $issue  a tényleges kiállítás; a kiállított bizonylatot adja vissza
     */
    private function issuePendingInvoice(Closure $issue): void
    {
        $invoice = Invoice::on($this->dbConnection)->find($this->invoiceId);

        if (! $invoice || $invoice->status !== InvoiceStatus::Pending) {
            return;
        }

        try {
            $issued = $issue($invoice);

            ArchiveInvoicePdfJob::dispatch($issued->id, $this->dbConnection);
            SendInvoiceJob::dispatch($issued->id, $this->dbConnection);
        } catch (InvoiceProviderUnavailableException $e) {
            throw $e;
        } catch (InvoiceProviderException $e) {
            $invoice->update([
                'status' => InvoiceStatus::Failed,
                'failure_reason' => $e->getMessage(),
            ]);
            report($e);
        }
    }

    /**
     * Az összes tries kimerült (tartósan tranziens hiba) - jelöljük "failed"
     * állapotúnak, hogy látszódjon, kézi beavatkozás kell.
     */
    public function failed(Throwable $e): void
    {
        Invoice::on($this->dbConnection)
            ->where('id', $this->invoiceId)
            ->where('status', InvoiceStatus::Pending)
            ->update([
                'status' => InvoiceStatus::Failed,
                'failure_reason' => $e->getMessage(),
            ]);
    }
}
