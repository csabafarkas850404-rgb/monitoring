<?php

namespace App\Jobs;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class CancelInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  string  $dbConnection  az Invoice régiós MySQL kapcsolatának neve -
     *                                lásd CreateInvoiceJob docblockja (a Queueable
     *                                trait már foglalja a $connection nevet a QUEUE
     *                                kapcsolathoz, ezért más néven).
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
        public readonly ?string $reason = null,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(InvoiceService $invoiceService): void
    {
        $invoice = Invoice::on($this->dbConnection)->find($this->invoiceId);

        if (! $invoice || $invoice->status === InvoiceStatus::Cancelled) {
            // Idempotens no-op: már sztornózva (vagy törölve).
            return;
        }

        try {
            $creditNote = $invoiceService->cancelInvoice($invoice, $this->reason);

            // A sztornó (credit note) is valódi, a providernél kiállított
            // dokumentum - lásd ArchiveInvoicePdfJob/SendInvoiceJob
            // docblockjait, ugyanaz az indoklás, mint az eredeti számla
            // kiállításánál (CreateInvoiceJob).
            ArchiveInvoicePdfJob::dispatch($creditNote->id, $this->dbConnection);
            SendInvoiceJob::dispatch($creditNote->id, $this->dbConnection);
        } catch (InvoiceProviderUnavailableException $e) {
            throw $e;
        } catch (InvoiceProviderException $e) {
            // Korábban ez csak report()-olt, semmilyen mezőt nem állított -
            // kívülről a számla úgy nézett ki, mintha a sztornó sikeres lett
            // volna (státusza változatlanul Issued/Sent maradt). Ez a két
            // mező teszi láthatóvá az állapotot (lásd
            // App\Services\InvoiceReconciliationService::failedCancellations()).
            report($e);

            $invoice->update([
                'cancellation_failed_at' => now(),
                'cancellation_failure_reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Az összes tries kimerült (tartósan tranziens hiba) - ugyanaz a két
     * mező jelzi kívülről az állapotot, mint a permanens hiba ágán (lásd
     * handle() docblockjét).
     */
    public function failed(Throwable $e): void
    {
        Invoice::on($this->dbConnection)
            ->where('id', $this->invoiceId)
            ->whereNull('cancellation_failed_at')
            ->update([
                'cancellation_failed_at' => now(),
                'cancellation_failure_reason' => $e->getMessage(),
            ]);
    }
}
