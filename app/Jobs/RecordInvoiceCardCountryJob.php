<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;
use Throwable;

/**
 * A számla helybizonyítékai közé a kártyát kibocsátó bank országa (Stripe:
 * a PaymentIntent utolsó terhelésének payment_method_details.card.country
 * mezője). EU-s elektronikus szolgáltatásnál a vevő helyét bizonyítékkal kell
 * alátámasztani, és a számlázási címet a vevő maga adja meg - a kártya
 * országa harmadik féltől (a banktól) származik. Az eltérést a napi
 * egyeztetés jelzi (lásd InvoiceReconciliationService::
 * locationEvidenceMismatches()).
 *
 * Külön job, nem a CreatePendingInvoiceJob része: az csak saját DB-írás, egy
 * Stripe-kiesés ne késleltesse a számlát. A számla kiállítását nem érinti, a
 * bizonyíték utólag kerül a sorra.
 */
class RecordInvoiceCardCountryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(
        public readonly int $invoiceId,
        public readonly string $dbConnection,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    /**
     * Nem kártyás fizetésnél (pl. Link) nincs kártya-ország - ilyenkor nincs
     * mit rögzíteni, és az egyeztetés a többi bizonyítékot nézi. A Stripe-nál
     * nem létező PaymentIntent (pl. az admin fizetés-szimulátor kitalált
     * azonosítója) nem tranziens hiba: újrapróbálás nélkül kilép.
     */
    public function handle(): void
    {
        $invoice = Invoice::on($this->dbConnection)->find($this->invoiceId);

        if (! $invoice || $invoice->card_country !== null || $invoice->stripe_payment_intent_id === null) {
            return;
        }

        try {
            $paymentIntent = Cashier::stripe()->paymentIntents->retrieve($invoice->stripe_payment_intent_id, [
                'expand' => ['latest_charge'],
            ]);
        } catch (InvalidRequestException $e) {
            if ($e->getHttpStatus() !== 404) {
                throw $e;
            }

            Log::warning('A számla PaymentIntentje nem található a Stripe-nál - a kártya országa nem rögzíthető.', [
                'invoice_id' => $invoice->id,
                'payment_intent_id' => $invoice->stripe_payment_intent_id,
            ]);

            return;
        }

        $cardCountry = data_get($paymentIntent->toArray(), 'latest_charge.payment_method_details.card.country');

        if (! is_string($cardCountry) || preg_match('/^[A-Za-z]{2}$/', $cardCountry) !== 1) {
            return;
        }

        $invoice->update(['card_country' => strtoupper($cardCountry)]);
    }

    /**
     * Minden próbálkozás elhasalt (tartós Stripe-hiba): a számla kártya-ország
     * nélkül marad, és ha más bizonyíték sem erősíti meg a számlázási címet,
     * a napi egyeztetés jelzi.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Nem sikerült rögzíteni a számla kártya-országát - minden próbálkozás elhasalt.', [
            'exception' => $e,
            'invoice_id' => $this->invoiceId,
        ]);
    }
}
