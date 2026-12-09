<?php

namespace App\Jobs;

use App\DTOs\InvoiceItemData;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Exceptions\MissingBillingDetailsException;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\VatRateResolver;
use App\Support\JobBackoff;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A "pending" Invoice létrehozása (BillingAccount::firstOrCreate + saját
 * MySQL write) - korábban ez a StripeWebhookController::queueInvoiceForPayment()
 * RÉSZE volt, SZINKRON, és minden hibáját (a MissingBillingDetailsException
 * kivételével) csendben, végleg elnyelte (Log::error(), retry nélkül) -
 * ugyanazzal az indoklással, mint a webhook többi saját logikája (lásd
 * /admin/docs/payment 1.4 pont): ne generáljon felesleges Stripe-retry-t egy
 * csak-saját hibából. Ez viszont azt jelentette, hogy egy TRANZIENS helyi
 * hiba (pl. a DB-kapcsolat pont akkor esik ki) a számlázást VÉGLEGESEN,
 * nyomtalanul elveszítette - a napi egyeztetés (InvoiceReconciliationService::
 * orphanedPayments()) ezt csak a Stripe-fizetés oldaláról, közvetve vette
 * volna észre.
 *
 * Ezt a lépést emeltük ki queue jobba - ugyanaz a minta, mint a
 * CreateInvoiceJob-nál (lásd ott a docblockot): a tranziens hibák a queue
 * backoff()-jával automatikusan újrapróbálásra kerülnek, admin-beavatkozás
 * nélkül.
 */
class CreatePendingInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly int $userId,
        public readonly string $idempotencyKey,
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $description,
        public readonly ?string $stripePaymentIntentId,
        public readonly ?string $stripeSubscriptionId,
        // A Stripe Tax által ténylegesen kiszámolt, Billingo-kompatibilis
        // áfakulcs (pl. "19%") - lásd VatRateResolver::fromStripeAmounts().
        // Null, ha nincs (automatic_tax nincs
        // bekapcsolva, vagy a kiszámolt kulcsot a Billingo Vat enumja nem
        // ismeri, pl. egy amerikai tört sales-tax ráta) - ilyenkor a
        // handle() a App\Services\VatRateResolver-en keresztül a vevő
        // országa szerinti config('invoicing.vat_rates')-ra, végső esetben
        // a config('invoicing.default_vat_rate')-ra esik vissza.
        public readonly ?string $vatRate = null,
        // A fizetés időpontja (Stripe) - a számla teljesítési dátuma, lásd
        // InvoiceService::buildCreateInvoiceData().
        public readonly ?CarbonInterface $paidAt = null,
        // A checkout indításakor felismert ország (helybizonyíték, lásd
        // PaymentController::locationEvidenceAttributes()) - null, ha nincs
        // (pl. előfizetés megújítása, ilyenkor lásd ipCountry()).
        public readonly ?string $requestCountry = null,
    ) {}

    /**
     * Rövidebb backoff-lista, mint a providert hívó jobokénál (CreateInvoiceJob
     * stb.) - ez a lépés kizárólag saját MySQL-írás, nincs benne külső API
     * hívás, egy tranziens hiba (pl. rövid DB-kapcsolat kiesés) jellemzően
     * percek alatt, nem órák alatt oldódik meg.
     */
    public function backoff(): array
    {
        return JobBackoff::SHORT;
    }

    public function handle(InvoiceService $invoiceService, VatRateResolver $vatRateResolver): void
    {
        if ($this->amount <= 0) {
            return;
        }

        // A törölt (anonimizált) fiók fizetéséről is számla jár: a törlés előtt
        // kifizetett, de csak utána feldolgozott fizetés is számlaköteles, és a
        // számlázási adatok a törlés után is megmaradnak (lásd AccountDeletionService).
        $user = User::withTrashed()->find($this->userId);

        if (! $user) {
            return;
        }

        try {
            $billingAccount = BillingAccount::firstOrCreate(
                ['user_id' => $user->id],
                ['name' => $user->name, 'email' => $user->email],
            );

            $taxCountry = $billingAccount->billing_address?->countryCode;
            $vatRate = $vatRateResolver->resolve($this->vatRate, $taxCountry, $billingAccount->isReverseCharge());

            $invoice = $invoiceService->createPendingInvoice(
                billingAccount: $billingAccount,
                idempotencyKey: $this->idempotencyKey,
                items: [
                    new InvoiceItemData(
                        name: $this->description,
                        quantity: 1,
                        // A vevő saját nyelvén, nem az aktuális (queue worker
                        // kontextusban amúgy sem megbízható) app-locale-on -
                        // lásd InvoiceService::buildCreateInvoiceData() ugyanezt
                        // a mintát a "language" mezőnél.
                        unit: __('billing.invoice_item_unit_piece', [], $user->locale ?? config('invoicing.language')),
                        unitPrice: $this->amount,
                        unitPriceType: 'gross',
                        tax: new TaxData($vatRate),
                    ),
                ],
                paymentMethod: InvoicePaymentMethod::Card,
                currency: $this->currency,
                stripePaymentIntentId: $this->stripePaymentIntentId,
                stripeSubscriptionId: $this->stripeSubscriptionId,
                paidAt: $this->paidAt,
                taxCountry: $taxCountry !== null ? strtoupper($taxCountry) : null,
                ipCountry: $this->ipCountry($billingAccount),
            );

            CreateInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());

            if ($invoice->stripe_payment_intent_id !== null && $invoice->card_country === null) {
                RecordInvoiceCardCountryJob::dispatch($invoice->id, $invoice->getConnectionName());
            }
        } catch (MissingBillingDetailsException $e) {
            // A queue ne próbálja újra ugyanazokkal az adatokkal. Ilyenkor
            // Invoice sor sem jön létre, és ezt semmi nem pótolja magától: a
            // napi egyeztetés "számla nélküli fizetésként" (orphaned_payments)
            // jelzi az adminnak, aki kézzel állítja ki. A checkout a hiányos
            // számlázási adatot előre kiszűri (lásd PaymentController::
            // redirectToBillingIfIncomplete()), ez tehát rendellenes eset.
            Log::warning('Számla kiállítása kimarad: hiányos számlázási adatok.', [
                'user_id' => $this->userId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * A vásárláskori ország: a checkout indításáé, ennek híján (előfizetés
     * megújítása - nincs a usertől érkező kérés) ugyanazon előfizetés
     * legutóbbi, ilyen bizonyítékkal rendelkező számlájáé, vagyis az
     * előfizetést indító eszközé. Enélkül minden megújítás egyetlen
     * bizonyítékra (a kártya országára) maradna, és pl. egy külföldi
     * kibocsátású (Revolut, Wise) kártyás hazai vevő minden hónapban
     * eltérésként jelenne meg.
     */
    private function ipCountry(BillingAccount $billingAccount): ?string
    {
        if ($this->requestCountry !== null || $this->stripeSubscriptionId === null) {
            return $this->requestCountry;
        }

        return Invoice::on($billingAccount->getConnectionName())
            ->where('stripe_subscription_id', $this->stripeSubscriptionId)
            ->whereNotNull('ip_country')
            ->latest('id')
            ->value('ip_country');
    }

    /**
     * Az összes tries kimerült (tartósan hibázó DB) - csak naplózzuk, a napi
     * egyeztetés (InvoiceReconciliationService::orphanedPayments()) ezt a
     * Stripe-fizetés oldaláról észre fogja venni, mert emiatt sosem jött
     * létre helyi Invoice sor.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Nem sikerült a számlát (pending) létrehozni a fizetéshez - minden próbálkozás elhasalt.', [
            'exception' => $e,
            'user_id' => $this->userId,
            'idempotency_key' => $this->idempotencyKey,
        ]);
    }
}
