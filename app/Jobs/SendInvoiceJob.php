<?php

namespace App\Jobs;

use App\Contracts\InvoiceProvider;
use App\Contracts\InvoiceSendingProvider;
use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceNotFoundException;
use App\Exceptions\InvoiceProviderException;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Models\Invoice;
use App\Models\User;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A kiállított számla (vagy sztornó/credit note) e-mailes kiküldése a
 * vevőnek a providernél (pl. Billingo) - lásd App\Contracts\
 * InvoiceSendingProvider. Az InvoiceStatus::Sent állapot (és maga ez a job)
 * korábban léteztek a kódban (a cancelInvoice() már ellenőrizte, hogy egy
 * "sent" számla is sztornózható), de semmi nem állította ténylegesen erre az
 * állapotra - ez pótolja a hiányzó orkesztrációt.
 *
 * Csak akkor küld ténylegesen, ha az aktív InvoiceProvider támogatja
 * (implementálja az InvoiceSendingProvider-t) - ugyanaz a capability-check
 * minta, mint ArchiveInvoicePdfJob-nál az InvoicePdfProvider-re. Ha nem
 * támogatja, csendes no-op (nem hiba).
 *
 * Azért külön job (nem a CreateInvoiceJob/CancelInvoiceJob része), hogy egy
 * lassú/sikertelen e-mail-kiküldés SOSE akadályozza vagy késleltesse magát a
 * számla kiállítását/sztornózását.
 */
class SendInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    /**
     * @param  string  $dbConnection  az Invoice MySQL kapcsolatának neve - lásd
     *                                App\Jobs\CreateInvoiceJob docblockja
     *                                ugyanerről az indoklásról.
     * @param  string[]  $recipientEmails  üres tömb esetén a provider a
     *                                     partner alapértelmezett e-mail címét
     *                                     használja - lásd InvoiceSendingProvider.
     */
    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
        public readonly array $recipientEmails = [],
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

        if (! $invoice || $invoice->status !== InvoiceStatus::Issued || ! $invoice->provider_invoice_id) {
            // Már elküldve (korábbi futás, lásd a Sent állapotot), vagy még
            // nincs is kiállítva/már sztornózva - idempotens no-op,
            // biztonságos duplán is lefuttatni.
            return;
        }

        if (! $provider instanceof InvoiceSendingProvider) {
            Log::info('SendInvoiceJob: az aktív invoice provider nem támogatja az e-mailes kiküldést, kihagyva.', [
                'invoice_id' => $invoice->id,
                'provider' => $invoice->provider,
            ]);

            return;
        }

        try {
            $provider->sendInvoice($invoice->provider_invoice_id, $this->recipientEmails ?: $this->currentRecipientEmails($invoice));
        } catch (InvoiceNotFoundException $e) {
            // A dokumentum már nem létezik a providernél - újrapróbálás nem
            // segítene, nem dobjuk tovább.
            report($e);

            $this->markSendFailed($invoice, $e->getMessage());

            return;
        } catch (InvoiceProviderUnavailableException $e) {
            // Tranziens - dobjuk tovább, hogy a queue a backoff() szerint újrapróbálja.
            throw $e;
        } catch (InvoiceProviderException $e) {
            // Egyéb, tartósan hibás állapot - újrapróbálás ugyanazokkal az
            // adatokkal nem segítene. A send_failed_at/send_failure_reason
            // teszi láthatóvá kívülről az állapotot (ugyanaz a minta, mint
            // CreateInvoiceJob/CancelInvoiceJob-nál) - anélkül a számla
            // "Issued" állapotban maradt volna, megkülönböztethetetlenül
            // attól, mintha a kiküldés még meg sem történt volna.
            report($e);

            $this->markSendFailed($invoice, $e->getMessage());

            return;
        }

        $invoice->update(['status' => InvoiceStatus::Sent]);
    }

    /**
     * Kifejezett címzett nélkül a küldés pillanatában érvényes számlázási
     * e-mail-cím, annak hiányában a fiók e-mail-címe kapja a számlát - nem a
     * provider ügyfelénél (Billingo partner) az első számlakor eltárolt cím,
     * ami azóta megváltozhatott. Korábban üres címzettlistával ment a kérés,
     * így a számla a régi címre ment (egy randi-alkalmazásnál akár egy volt
     * partner vagy a munkahely postafiókjába). Ha egyik sincs (pl. törölt
     * fiók), marad a provider ügyfelének címe.
     *
     * @return list<string>
     */
    private function currentRecipientEmails(Invoice $invoice): array
    {
        $billingAccount = $invoice->billingAccount;

        if ($billingAccount === null) {
            return [];
        }

        $email = $billingAccount->email ?: User::findCached($billingAccount->user_id)?->email;

        return $email ? [$email] : [];
    }

    private function markSendFailed(Invoice $invoice, string $reason): void
    {
        $invoice->update([
            'send_failed_at' => now(),
            'send_failure_reason' => $reason,
        ]);
    }

    /**
     * Az összes tries kimerült (tartósan tranziens hiba) - ugyanaz a két
     * mező jelzi kívülről az állapotot, mint a permanens hiba ágain.
     */
    public function failed(Throwable $e): void
    {
        Invoice::on($this->dbConnection)
            ->where('id', $this->invoiceId)
            ->whereNull('send_failed_at')
            ->update([
                'send_failed_at' => now(),
                'send_failure_reason' => $e->getMessage(),
            ]);
    }
}
