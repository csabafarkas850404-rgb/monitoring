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
use Throwable;

/**
 * A számla tényleges kiállítása a providernél - ez hívja az InvoiceProvider
 * contractot, SOHA nem közvetlenül a Billingo (vagy bármely más provider)
 * API-t. Így nem blokkolja a Stripe webhook HTTP választ (lásd
 * StripeWebhookController), és a providernél fellépő átmeneti hibák
 * (timeout, rate limit, 5xx) automatikusan újrapróbálásra kerülnek.
 */
class CreateInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, IssuesPendingInvoice, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  string  $dbConnection  az Invoice MySQL kapcsolatának neve - a job
     *                                serializálva megy a queue-ba, ezért explicit
     *                                át kell adni. NEM azonos a Queueable trait
     *                                $connection property-jével (ami a QUEUE
     *                                kapcsolatot jelenti, pl. redis/sync) - ezért
     *                                más néven.
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    /**
     * Exponenciálisan növekvő backoff a tranziens provider hibákra (10s,
     * 30s, 2perc, 10perc, 30perc, 1óra, 3óra, 6óra) - a monitoring-queue-worker
     * konténer (docker-compose.yml) folyamatosan fut (restart: unless-
     * stopped), tehát a több órás késleltetésű újrapróbálkozások is
     * ténylegesen le fognak futni, nem vesznek el.
     */
    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    /**
     * A kiállítás után a számla előtt visszautalt összegek helyesbítése is
     * elindul (lásd InvoiceService::documentDeferredRefunds()). Ennek hibája
     * nem teszi sikertelenné a már kiállított számlát: a napi egyeztetés
     * (undocumented_refunds) újrapróbálja.
     */
    public function handle(InvoiceService $invoiceService): void
    {
        $this->issuePendingInvoice(function (Invoice $invoice) use ($invoiceService): Invoice {
            $issued = $invoiceService->issueInvoice($invoice);

            try {
                $invoiceService->documentDeferredRefunds($issued);
            } catch (Throwable $e) {
                report($e);
            }

            return $issued;
        });
    }
}
