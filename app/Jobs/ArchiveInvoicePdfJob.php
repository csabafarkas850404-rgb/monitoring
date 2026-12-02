<?php

namespace App\Jobs;

use App\Contracts\InvoicePdfProvider;
use App\Contracts\InvoiceProvider;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Models\Invoice;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * A providernél (pl. Billingo) kiállított számla PDF-jének letöltése és
 * tartós, saját archívumba mentése (lásd config/filesystems.php
 * "s3_invoices" disk és App\Contracts\InvoicePdfProvider).
 *
 * Miért kell ez a `public_url` (lásd InvoiceService::issueInvoice()) mellé:
 * az egy a PROVIDERnél hosztolt link, aminek a hosszú távú elérhetősége a mi
 * kontrollunkon kívül eső tényezőktől függ (provider-oldali megőrzési
 * politika, API-kulcs visszavonás, providerváltás stb.), miközben egy
 * kiállított számla jogi megőrzési kötelezettség alá esik (Magyarországon a
 * számviteli törvény szerint jellemzően 8 év) - ezért kell egy, a
 * providertől független, saját másolat is.
 *
 * Csak akkor tölt le/ír ténylegesen, ha az aktív InvoiceProvider támogatja a
 * PDF letöltést (implementálja az InvoicePdfProvider-t) - ugyanaz a
 * capability-check minta, mint InvoiceService::cancelInvoice()-nál az
 * InvoiceCancellationProvider-re. Ha nem támogatja, csendes no-op (nem hiba).
 *
 * Azért külön job (nem a CreateInvoiceJob/InvoiceService része), hogy egy
 * lassú/sikertelen PDF-letöltés/archiválás SOSE akadályozza vagy
 * késleltesse magának a számlának a kiállítását - a számla `status`-a
 * (Issued) a providernél már megtörtént kiállítást tükrözi, ettől
 * függetlenül retry-elhető az archiválás.
 */
class ArchiveInvoicePdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  string  $dbConnection  az Invoice régiós MySQL kapcsolatának neve -
     *                                lásd App\Jobs\CreateInvoiceJob docblockja
     *                                ugyanerről az indoklásról.
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    /**
     * Exponenciálisan növekvő backoff a tranziens provider hibákra - ugyanaz
     * a minta, mint a többi invoice-jobnál (10s, 30s, 2perc, 10perc, 30perc,
     * 1óra, 3óra, 6óra).
     */
    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(InvoiceProvider $provider): void
    {
        $invoice = Invoice::on($this->dbConnection)->find($this->invoiceId);

        if (! $invoice || $invoice->pdf_path || ! $invoice->provider_invoice_id) {
            // Már archiválva (korábbi futás), vagy még nincs is kiállítva a
            // providernél - idempotens no-op, biztonságos duplán is
            // lefuttatni.
            return;
        }

        if (! $provider instanceof InvoicePdfProvider) {
            Log::info('ArchiveInvoicePdfJob: az aktív invoice provider nem támogatja a PDF letöltést, kihagyva.', [
                'invoice_id' => $invoice->id,
                'provider' => $invoice->provider,
            ]);

            return;
        }

        try {
            $pdfContent = $provider->downloadPdf($invoice->provider_invoice_id);
        } catch (InvoiceNotFoundException $e) {
            // A dokumentum már nem létezik a providernél (pl. törölték) -
            // újrapróbálás nem segítene, nem dobjuk tovább.
            report($e);

            return;
        } catch (InvoiceProviderUnavailableException $e) {
            // Tranziens - dobjuk tovább, hogy a queue a backoff() szerint újrapróbálja.
            throw $e;
        } catch (InvoiceProviderException $e) {
            // Egyéb, tartósan hibás állapot - újrapróbálás ugyanazokkal az
            // adatokkal nem segítene, csak naplózzuk.
            report($e);

            return;
        }

        // Védőháló minden providerre: csak valódi PDF-et archiválunk. Egy
        // hibaüzenet (pl. a Billingo "még generálódik" JSON-ja) különben
        // csendben "kész" számlaként kerülne az archívumba, és a user
        // letöltéskor egy üres/hibás fájlt kapna.
        if (! str_starts_with($pdfContent, '%PDF-')) {
            throw new RuntimeException("A provider nem PDF-et adott vissza (invoice id: {$invoice->id}) - újrapróbálás később.");
        }

        $path = $this->makePath($invoice);

        // A disk 'throw' => false-ra van állítva (lásd config/filesystems.php
        // - ugyanaz a minta, mint a meglévő 's3'/'s3_audits' diszkeken),
        // tehát put() hiba esetén csendben false-t adna vissza kivétel
        // helyett - itt explicit ellenőrizzük és dobunk, hogy a queue
        // retry/backoff ténylegesen aktiválódjon egy tranziens S3 hibánál.
        $written = Storage::disk('s3_invoices')->put($path, $pdfContent, [
            'ContentType' => 'application/pdf',
        ]);

        if (! $written) {
            throw new RuntimeException("Nem sikerült a(z) \"{$path}\" számla PDF-et S3-ra írni (invoice id: {$invoice->id}).");
        }

        $invoice->update(['pdf_path' => $path]);
    }

    /**
     * Hive-stílusú (év/hónap) partícionálás, hasonlóan az audit log
     * archívumhoz - egyszerű, kiszámítható elérési út, amiben az
     * invoice_id + provider_invoice_id garantálja az egyediséget.
     */
    private function makePath(Invoice $invoice): string
    {
        $issuedAt = $invoice->issued_at ?? now();

        return sprintf(
            'invoices/year=%s/month=%s/%s-%s.pdf',
            $issuedAt->format('Y'),
            $issuedAt->format('m'),
            $invoice->id,
            $invoice->provider_invoice_id,
        );
    }

    /**
     * Az összes tries kimerült (tartósan tranziens hiba) - csak naplózzuk,
     * NEM állítjuk a számla saját status/failure_reason mezőit (azok a
     * providernél már ténylegesen megtörtént kiállítást tükrözik) - kézi
     * beavatkozással (pl. a job manuális újra-dispatch-elésével) pótolható.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Számla PDF archiválása véglegesen sikertelen.', [
            'invoice_id' => $this->invoiceId,
            'exception' => $e->getMessage(),
        ]);
    }
}
