<?php

namespace App\Services;

use App\Contracts\InvoiceCancellationProvider;
use App\Contracts\InvoicePartialCreditNoteProvider;
use App\Contracts\InvoiceProvider;
use App\Contracts\InvoiceRecoveryProvider;
use App\DTOs\BillingCustomerData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Exceptions\MissingBillingDetailsException;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Application service - ez orkesztrálja a saját domain adatokat (Invoice,
 * InvoiceItem, BillingAccount) és az InvoiceProvider contractot. Ez az
 * EGYETLEN hely, ahol üzleti szabályok (idempotencia, státuszgépezet,
 * sztornó-mint-új-számla) vannak - a providerek (Billingo stb.) ezekről
 * semmit nem tudnak, csak "hozz létre egy számlát ezekkel az adatokkal".
 */
class InvoiceService
{
    public function __construct(
        private readonly InvoiceProvider $provider,
    ) {}

    /**
     * "pending" Invoice + InvoiceItem sorok létrehozása a saját
     * adatbázisunkban. Szándékosan NEM hívja a providert (gyors, tisztán DB
     * write - ezt hívja szinkron a webhook handler). A tényleges kiállítást
     * az issueInvoice() végzi, amit érdemes queue jobból hívni.
     *
     * Idempotens: párhuzamos/duplikált hívás esetén (pl. duplán lefutó
     * webhook) is csak egyetlen Invoice jön létre ugyanazzal az
     * idempotency_key-jel - az egyediséget DB unique constraint garantálja,
     * nem csak egy check-then-act (verseny biztos).
     *
     * @param  InvoiceItemData[]  $items
     * @param  ?string  $currency  A ténylegesen fizetett (Stripe-tól kapott) pénznem
     *                             ISO kódja, nagybetűvel (pl. "EUR") - null esetén a
     *                             config('invoicing.currency') alapértékre esik vissza
     *                             (ez marad meg a legtöbb tesztnek, amit nem érdekel a
     *                             pénznem). A valós fizetési webhook (lásd
     *                             StripeWebhookController::queueInvoiceForPayment())
     *                             MINDIG explicit átadja - lásd CreatePendingInvoiceJob.
     * @param  ?CarbonInterface  $paidAt  A fizetés időpontja (Stripe): a számla teljesítési
     *                                    dátuma - null esetén a kiállítás napja (lásd
     *                                    buildCreateInvoiceData()).
     * @param  ?string  $taxCountry  A számlázási cím országa, amiből az áfakulcs
     *                               készült - helybizonyíték, lásd az invoices
     *                               create migration tax_country oszlopát.
     * @param  ?string  $ipCountry  A vásárláskori kérés országa (helybizonyíték).
     */
    public function createPendingInvoice(
        BillingAccount $billingAccount,
        string $idempotencyKey,
        array $items,
        InvoicePaymentMethod $paymentMethod,
        ?string $currency = null,
        ?string $stripePaymentIntentId = null,
        ?string $stripeSubscriptionId = null,
        ?CarbonInterface $paidAt = null,
        ?string $taxCountry = null,
        ?string $ipCountry = null,
    ): Invoice {
        // A BillingAccount kapcsolatát vesszük át (a sima alapértelmezett
        // MySQL connection, lásd /admin/docs/invoicing 1.5), hogy az Invoice és
        // InvoiceItem is ugyanazon a kapcsolaton jöjjön létre.
        $connection = $billingAccount->getConnectionName();

        $existing = Invoice::on($connection)->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            return $existing;
        }

        if (! $billingAccount->hasCompleteBillingDetails()) {
            throw new MissingBillingDetailsException(
                "A BillingAccount (#{$billingAccount->id}) számlázási adatai hiányosak (név/cím) - számla nem állítható ki."
            );
        }

        try {
            return DB::connection($connection)->transaction(function () use ($billingAccount, $connection, $idempotencyKey, $items, $paymentMethod, $currency, $stripePaymentIntentId, $stripeSubscriptionId, $paidAt, $taxCountry, $ipCountry) {
                [$subtotal, $tax, $total] = $this->sumItems($items);

                $invoice = Invoice::on($connection)->create([
                    'billing_account_id' => $billingAccount->id,
                    'idempotency_key' => $idempotencyKey,
                    'type' => InvoiceType::Invoice,
                    'provider' => config('invoicing.provider'),
                    'status' => InvoiceStatus::Pending,
                    // strtoupper(): a hívók (pl. Stripe webhook payload)
                    // kisbetűs pénznem-kódot is adhatnak ("huf") - a Billingo
                    // SDK szigorúan, nagybetű-érzékenyen validál a Currency
                    // enumra, ezért itt, az egyetlen tárolási ponton
                    // normalizálunk, nem bízva rá minden egyes hívóra.
                    'currency' => strtoupper($currency ?? config('invoicing.currency')),
                    'payment_method' => $paymentMethod->value,
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'total' => $total,
                    'stripe_payment_intent_id' => $stripePaymentIntentId,
                    'stripe_subscription_id' => $stripeSubscriptionId,
                    'paid_at' => $paidAt,
                    'tax_country' => $taxCountry,
                    'ip_country' => $ipCountry,
                ]);

                foreach ($items as $item) {
                    $lineAmounts = $this->splitNetGross($item);

                    // $invoice->items() automatikusan az Invoice (régiós) kapcsolatát örökli.
                    $invoice->items()->create([
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit,
                        'unit_price' => $item->unitPrice,
                        'unit_price_type' => $item->unitPriceType,
                        'vat_rate' => $item->tax->rate,
                        'net_amount' => $lineAmounts['net'],
                        'gross_amount' => $lineAmounts['gross'],
                        'comment' => $item->comment,
                    ]);
                }

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Verseny-helyzet: időközben egy másik folyamat már létrehozta ugyanezzel a
            // kulccsal - az ő eredményét adjuk vissza, nem hibázunk és nem duplikálunk.
            return Invoice::on($connection)->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    /**
     * A "pending" Invoice tényleges kiállítása a providernél. Idempotens:
     * ha az Invoice már nem "pending" (mert egy korábbi job-futás már
     * feldolgozta), no-op.
     *
     * KÉT egymástól független védelem egy sikeres providerhívás után
     * bekövetkező, EZUTÁNI helyi hiba (pl. DB-kapcsolat megszakad pont
     * akkor) ellen - enélkül egy queue-retry úgy látná, a számla még mindig
     * "pending", és ÚJRA meghívná a providert, ami (mivel a Billingo
     * createDocument() hívás nem kap idempotency-kulcsot) egy VALÓDI,
     * DUPLIKÁLT számlát hozna létre Billingónál:
     *
     * 1. Cache::lock() - kizárja, hogy KÉT folyamat (pl. egy még futó/retry
     *    alatt lévő job ÉS egy konkurensen indított "stuck pending"
     *    újrapróbálkozás, lásd InvoiceReconciliationService::autoFix())
     *    egyszerre hívja meg a providert ugyanerre a számlára. Nem blokkoló
     *    (get(), nem block()) - ha valaki más már dolgozik rajta, egyszerűen
     *    visszalépünk, nem várakoztatjuk a queue workert. 5 perces TTL: ha a
     *    zárat tartó folyamat összeomlana, magától feloldódik, nem marad
     *    örökre zárva.
     * 2. provider_invoice_id azonnali, önálló mentése a createInvoice()
     *    hívás UTÁN, MIELŐTT bármi mást csinálnánk - ha a lenti teljes
     *    update() emiatt hasalna el, a számla helyi állapota "pending"
     *    marad, DE a provider_invoice_id már el van mentve, tehát egy
     *    következő próbálkozás (a fenti feltétel alapján) NEM hoz létre újat
     *    Billingónál, hanem a meglévőt kérdezi le (retrieveInvoice()) és
     *    fejezi be a helyi véglegesítést abból.
     */
    public function issueInvoice(Invoice $invoice): Invoice
    {
        if ($invoice->status !== InvoiceStatus::Pending) {
            return $invoice;
        }

        $lock = Cache::lock("invoice_issue:{$invoice->id}", 300);

        if (! $lock->get()) {
            return $invoice->fresh();
        }

        try {
            // Újraellenőrzés a zár megszerzése UTÁN - amíg vártunk (vagy meg
            // sem próbáltuk, csak most olvassuk újra), egy másik folyamat már
            // befejezhette.
            $invoice = $invoice->fresh();
            if ($invoice->status !== InvoiceStatus::Pending) {
                return $invoice;
            }

            $billingAccount = $invoice->billingAccount;

            if ($invoice->provider_invoice_id) {
                $result = $this->provider->retrieveInvoice($invoice->provider_invoice_id);
            } else {
                $result = $this->createAtProvider($invoice, $billingAccount);

                $invoice->forceFill(['provider_invoice_id' => $result->providerInvoiceId])->save();
            }

            $invoice->update([
                'provider_invoice_id' => $result->providerInvoiceId,
                'provider_customer_ref' => $result->providerCustomerRef,
                'provider_status' => $result->providerStatus,
                'invoice_number' => $result->invoiceNumber,
                'public_url' => $result->publicUrl,
                // A providernél ténylegesen kiállított végösszeg - az egyeztetés
                // ezt veti össze a beszedett összeggel (total).
                'provider_total' => $result->grossTotal ?? $invoice->provider_total,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
            ]);

            if ($result->providerCustomerRef) {
                $billingAccount->rememberProviderCustomerRef($invoice->provider, $result->providerCustomerRef);
            }

            // Az update() után a modell már a mentett állapotot tartja -
            // nem kell újra beolvasni.
            return $invoice;
        } finally {
            $lock->release();
        }
    }

    /**
     * A számla kiállítása a providernél, kettőzés nélkül. A Billingo
     * createDocument hívása nem idempotens: ha a válasz nem érkezik meg
     * (timeout, 5xx), de a Billingo közben kiállította a számlát, egy egyszerű
     * újrapróbálás egy második, a NAV-nak is bejelentett számlát állított ki
     * (a provider_invoice_id azonnali mentése csak a hívás UTÁNI hibát
     * fedte le). Ezért InvoiceRecoveryProvider esetén:
     * 1. az ügyfelet (Billingo partner) a kiállítás ELŐTT feloldjuk és
     *    elmentjük - az újrapróbálás ugyanazt használja;
     * 2. a kísérlet idejét a hívás előtt rögzítjük (provider_attempted_at);
     * 3. a provider a dokumentumra ráírja az idempotency_key-ből képzett
     *    jelölőt, és egy korábbi kísérlet után az újrapróbálás először ez
     *    alapján keres - ha a dokumentum megvan, azt veszi át.
     */
    private function createAtProvider(Invoice $invoice, BillingAccount $billingAccount): ProviderInvoiceResult
    {
        $data = $this->buildCreateInvoiceData($invoice, $billingAccount);

        if (! $this->provider instanceof InvoiceRecoveryProvider) {
            return $this->provider->createInvoice($data);
        }

        $customerRef = $this->provider->ensureCustomer($data->customer);

        if ($customerRef !== $data->customer->knownProviderCustomerRef) {
            $billingAccount->rememberProviderCustomerRef($invoice->provider, $customerRef);
            $data = $data->withCustomer($data->customer->withKnownProviderCustomerRef($customerRef));
        }

        if ($invoice->provider_attempted_at !== null
            && ($existing = $this->provider->findDocumentByReference($customerRef, $invoice->idempotency_key, $invoice->provider_attempted_at)) !== null) {
            return $existing;
        }

        $invoice->forceFill(['provider_attempted_at' => now()])->save();

        return $this->provider->createInvoice($data);
    }

    /**
     * Számla sztornózása. A credit note-ot (Billingo terminológiával
     * "cancellation document") ÚJ Invoice sorként tároljuk (type=credit_note,
     * related_invoice_id -> eredeti), nem az eredeti sor felülírásával - így
     * mindkét dokumentum (eredeti + sztornó) önállóan lekérdezhető marad,
     * ahogy a providernél is két külön dokumentum lesz.
     *
     * Ugyanaz a Cache::lock()-os védelem, mint issueInvoice()-nál (lásd ott a
     * docblockot), a duplikált providerhívás ellen. A "provider_invoice_id
     * azonnali mentése" trükköt itt NEM lehet ugyanígy alkalmazni (a credit
     * note egy ÚJ sor, ami csak a sikeres providerhívás UTÁN létezhet) -
     * ehelyett a credit note idempotency_key-je (idempotency_key.':cancellation')
     * alapján ismerjük fel, ha egy korábbi próbálkozás már létrehozta, de a
     * helyi tranzakció (credit note + eredeti számla lezárása) mégis
     * elhasalt utána. Ha a providerhívás sikerült, de MAGA a tranzakció
     * hasal el (ritka - pl. a folyamat összeomlik a két hívás között), egy
     * retry a providert IS újrahívná - ez a cancelInvoice() esetén (a
     * createInvoice()-tól eltérően) BIZTONSÁGOSAN elhasal (a Billingo
     * elutasítja egy már sztornózott dokumentum ismételt sztornózását),
     * tehát legfeljebb egy jelzett hibát okoz (cancellation_failed_at),
     * SOSEM csendes duplikációt. Ha a provider elvégezte a sztornót, de a
     * válasz nem ért vissza, a retry a hívás ELŐTT megkeresi a már létező
     * sztornó-dokumentumot (findExistingCancellation()), és azt veszi át.
     *
     * @throws LogicException ha a jelenlegi provider nem támogatja a sztornózást,
     *                        vagy a számla állapota nem sztornózható, vagy már
     *                        folyamatban van a sztornózása
     */
    public function cancelInvoice(Invoice $invoice, ?string $reason = null): Invoice
    {
        if (! $this->provider instanceof InvoiceCancellationProvider) {
            throw new LogicException(
                __('billing.errors.cancel_unsupported_provider', ['provider' => $invoice->provider])
            );
        }

        $connection = $invoice->getConnectionName();
        $cancellationIdempotencyKey = $invoice->idempotency_key.':cancellation';

        if ($existingCreditNote = $this->finalizeIfAlreadyCancelled($invoice, $connection, $cancellationIdempotencyKey)) {
            return $existingCreditNote;
        }

        if (! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Sent], true)) {
            throw new LogicException(__('billing.errors.cancel_invalid_status', ['status' => $invoice->status->value]));
        }

        $lock = Cache::lock("invoice_cancel:{$invoice->id}", 300);

        if (! $lock->get()) {
            throw new LogicException(__('billing.errors.cancel_already_in_progress', ['id' => $invoice->id]));
        }

        try {
            $invoice = Invoice::on($connection)->findOrFail($invoice->id);

            if ($existingCreditNote = $this->finalizeIfAlreadyCancelled($invoice, $connection, $cancellationIdempotencyKey)) {
                return $existingCreditNote;
            }

            if (! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Sent], true)) {
                return $invoice;
            }

            $result = $this->findExistingCancellation($invoice)
                ?? $this->provider->cancelInvoice($invoice->provider_invoice_id, $reason);

            return DB::connection($connection)->transaction(function () use ($invoice, $connection, $result, $cancellationIdempotencyKey) {
                $creditNote = Invoice::on($connection)->create([
                    'billing_account_id' => $invoice->billing_account_id,
                    'idempotency_key' => $cancellationIdempotencyKey,
                    'type' => InvoiceType::CreditNote,
                    'related_invoice_id' => $invoice->id,
                    'provider' => $invoice->provider,
                    'provider_invoice_id' => $result->providerInvoiceId,
                    'provider_status' => $result->providerStatus,
                    'invoice_number' => $result->invoiceNumber,
                    'status' => InvoiceStatus::Issued,
                    'currency' => $invoice->currency,
                    'payment_method' => $invoice->payment_method,
                    'subtotal' => -$invoice->subtotal,
                    'tax' => -$invoice->tax,
                    'total' => -$invoice->total,
                    'issued_at' => now(),
                ]);

                $invoice->update([
                    'status' => InvoiceStatus::Cancelled,
                    'cancelled_at' => now(),
                ]);

                return $creditNote;
            });
        } finally {
            $lock->release();
        }
    }

    /**
     * A számla sztornó-dokumentuma a providernél, ha az már létezik: egy
     * korábbi kísérlet sztornója elvégződhetett úgy is, hogy a válasz nem
     * ért vissza (timeout, 5xx), vagy a számlát kézzel sztornózták a
     * providernél. Egy ismételt sztornó hívás ilyenkor a provider
     * viselkedésétől függően hibát adna, és a számla tartósan "sikertelen
     * sztornó" maradna - helyette a meglévő dokumentumot vesszük át.
     * Mindig a sztornó hívás ELŐTT fut, ezért a retry is biztonságos.
     */
    private function findExistingCancellation(Invoice $invoice): ?ProviderInvoiceResult
    {
        if (! $this->provider instanceof InvoiceRecoveryProvider) {
            return null;
        }

        return $this->provider->findCancellationDocument(
            $invoice->provider_invoice_id,
            $invoice->provider_customer_ref,
            $invoice->issued_at ?? $invoice->created_at,
        );
    }

    /**
     * Ha egy korábbi próbálkozás már létrehozta a credit note-ot (lásd
     * cancelInvoice() docblockja), befejezi az eredeti számla lezárását (ha
     * az még nem történt meg) és visszaadja a meglévő credit note-ot -
     * enélkül egy retry újra meghívná a providert.
     */
    private function finalizeIfAlreadyCancelled(Invoice $invoice, string $connection, string $cancellationIdempotencyKey): ?Invoice
    {
        $existingCreditNote = Invoice::on($connection)->where('idempotency_key', $cancellationIdempotencyKey)->first();

        if (! $existingCreditNote) {
            return null;
        }

        if ($invoice->status !== InvoiceStatus::Cancelled) {
            $invoice->update([
                'status' => InvoiceStatus::Cancelled,
                'cancelled_at' => $existingCreditNote->issued_at ?? now(),
            ]);
        }

        return $existingCreditNote;
    }

    /**
     * Egy Stripe-visszatérítéshez tartozó számviteli dokumentum elindítása:
     * a helyesbítés összege MINDIG pontosan a visszatérített összeg.
     *
     * - Ha még nincs helyesbítés az eredeti számlához, és a visszatérítés
     *   fedi a teljes számlát: TELJES sztornó (CancelInvoiceJob).
     * - Minden más esetben RÉSZLEGES helyesbítő számla a visszatérített
     *   összegről (CreatePartialCreditNoteJob) - így egy korábbi részleges
     *   visszatérítés utáni maradék sem sztornózza újra a teljes eredeti
     *   számlát (ami a korábbi helyesbítéssel együtt a számla értékénél
     *   nagyobb összegű jóváírást adna).
     *
     * @return bool true, ha a teljes számla sztornója indult; false, ha
     *              részleges helyesbítő számla
     */
    public function dispatchRefundDocument(Invoice $invoice, int $refundAmount, string $partialIdempotencyKey, ?string $reason = null): bool
    {
        if ($refundAmount >= $invoice->total && ! $invoice->creditNote()->exists()) {
            CancelInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName(), $reason);

            return true;
        }

        $creditNote = $this->createPendingPartialCreditNote($invoice, $refundAmount, $partialIdempotencyKey);

        CreatePartialCreditNoteJob::dispatch($creditNote->id, $creditNote->getConnectionName());

        return false;
    }

    /**
     * Kiállított-e már a számla annyira, hogy helyesbíteni lehessen: a
     * sztornó és a módosító számla is a provider_invoice_id-re hivatkozik.
     */
    public function isDocumentable(Invoice $invoice): bool
    {
        return $invoice->type === InvoiceType::Invoice
            && in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Sent], true)
            && $invoice->provider_invoice_id !== null;
    }

    /**
     * A számla kiállítása ELŐTT visszautalt összegek helyesbítése. Ha a
     * visszatérítés idején a kifizetéshez még nem volt kiállított számla (a
     * számla-job még futott, a Billingo épp nem volt elérhető, vagy hiányzott
     * a számlázási adat), a Refund-sor invoice_id nélkül jön létre (lásd
     * App\Models\Refund docblockja), és a helyesbítés ide halasztódik.
     * Korábban ilyenkor elmaradt: a számla utána a teljes, már visszautalt
     * összegről ment ki.
     *
     * Hívja a CreateInvoiceJob a kiállítás után, és a napi egyeztetés
     * (InvoiceReconciliationService::autoFix()). A Refund-sort feltételes
     * update-tel "foglaljuk le" (invoice_id kitöltése), így két párhuzamos
     * hívás sem helyesbít kétszer.
     *
     * @return int az elindított helyesbítések száma
     */
    public function documentDeferredRefunds(Invoice $invoice): int
    {
        if (! $this->isDocumentable($invoice) || $invoice->stripe_payment_intent_id === null) {
            return 0;
        }

        $deferredRefunds = Refund::whereNull('invoice_id')
            ->where('stripe_payment_intent_id', $invoice->stripe_payment_intent_id)
            ->whereNotNull('provider_refund_id')
            ->where('status', 'processed')
            ->orderBy('id')
            ->get();

        $dispatched = 0;

        foreach ($deferredRefunds as $refund) {
            $claimed = Refund::whereKey($refund->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id]);

            if ($claimed !== 1) {
                continue;
            }

            // Friss állapot: az előző kör részleges helyesbítése már levonódik.
            $invoice = $invoice->fresh();
            $amount = min((int) $refund->amount, $invoice->refundableAmount());

            if ($amount <= 0) {
                report(new RuntimeException("Halasztott helyesbítés ({$refund->provider_refund_id}): a(z) #{$invoice->id} számla már teljesen helyesbítve van - egyeztesd a könyvelővel."));

                continue;
            }

            try {
                $this->dispatchRefundDocument(
                    $invoice,
                    $amount,
                    'stripe_refund:'.$refund->provider_refund_id,
                    __('billing.credit_note_reason_external_refund', [], 'hu'),
                );
            } catch (Throwable $e) {
                // A foglalást visszaadjuk: a következő egyeztetés újrapróbálja.
                Refund::whereKey($refund->id)->update(['invoice_id' => null]);

                throw $e;
            }

            $dispatched++;
        }

        return $dispatched;
    }

    /**
     * Egy MEGLÉVŐ, kiállított Invoice-hoz tartozó RÉSZLEGES helyesbítés
     * "pending" credit-note Invoice + InvoiceItem sorának létrehozása - pl.
     * egy előfizetés önkéntes, időarányos visszatérítéséhez, ahol a
     * Stripe-nál csak a hátralévő idő arányos részét utaljuk vissza, NEM a
     * teljes eredeti számla összegét (ellentétben a cancelInvoice()-zal,
     * ami a TELJES számlát sztornózza).
     *
     * KÉT-FÁZISÚ, ugyanaz a minta, mint createPendingInvoice() +
     * issueInvoice()-nál: ez itt gyors, tisztán DB write (szinkron hívható a
     * controllerből), a providert (Billingo) a tényleges kiállítás
     * (issuePartialCreditNote()) hívja, amit érdemes queue jobból hívni
     * (lásd CreatePartialCreditNoteJob). A két fázisra szándékosan van
     * szükség (NEM elég egy Cache::lock, mint cancelInvoice()-nál): egy
     * eredeti számlához TÖBB részleges helyesbítés is készülhet (lásd
     * AdminRefundController::refundableAmount()), tehát a providerhívás
     * előtti "intent" (refundAmount, idempotency key) nem tárolható egy
     * singleton mezőben az eredeti számlán - ehelyett saját, önálló Invoice
     * sora van minden egyes részleges helyesbítésnek, "pending" állapotban,
     * amíg a providerhívás nem zárja le.
     *
     * Idempotens az $idempotencyKey alapján (pl. a Stripe refund ID-jából
     * képezve), hogy egy duplán feldolgozott visszatérítés-kérés ne
     * duplikáljon helyesbítést - ugyanaz a unique constraint-es minta, mint
     * createPendingInvoice()-nál.
     */
    public function createPendingPartialCreditNote(
        Invoice $originalInvoice,
        int $refundAmount,
        string $idempotencyKey,
    ): Invoice {
        $connection = $originalInvoice->getConnectionName();

        $existing = Invoice::on($connection)->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            return $existing;
        }

        $vatRate = $originalInvoice->items()->value('vat_rate');

        if ($vatRate === null) {
            throw new LogicException("Az eredeti számlához (#{$originalInvoice->id}) nincs tétel, nem képezhető helyesbítés.");
        }

        // Az eredeti számla áfa-arányát vetítjük rá a ténylegesen visszautalt
        // (bruttó) összegre, hogy a helyesbítés nettó/áfa bontása konzisztens
        // maradjon az eredeti számláéval. A total mindig PONTOSAN a ténylegesen
        // visszautalt összeg - a subtotal ebből (nem fordítva) van visszaszámolva,
        // hogy ne legyen kerekítési eltérés a valós, Stripe-nál lezajlott
        // pénzmozgáshoz képest.
        $ratio = $originalInvoice->total > 0 ? min(1, $refundAmount / $originalInvoice->total) : 0;
        $creditTax = (int) round($originalInvoice->tax * $ratio);

        // Ha ez a helyesbítés a korábbiakkal együtt a teljes számlát lefedi,
        // az áfa a még el nem számolt maradék - így az összes helyesbítés áfája
        // pontosan az eredeti számla áfáját adja ki (nincs kerekítési eltérés).
        $previousCredits = Invoice::on($connection)
            ->where('related_invoice_id', $originalInvoice->id)
            ->where('type', InvoiceType::CreditNote)
            ->get(['total', 'tax']);

        if ($previousCredits->isNotEmpty() && abs($previousCredits->sum('total')) + $refundAmount >= $originalInvoice->total) {
            $creditTax = max(0, $originalInvoice->tax - abs($previousCredits->sum('tax')));
        }
        $creditTotal = $refundAmount;
        $creditSubtotal = $creditTotal - $creditTax;

        try {
            return DB::connection($connection)->transaction(function () use ($connection, $originalInvoice, $idempotencyKey, $creditTotal, $creditTax, $creditSubtotal, $vatRate) {
                $creditNote = Invoice::on($connection)->create([
                    'billing_account_id' => $originalInvoice->billing_account_id,
                    'idempotency_key' => $idempotencyKey,
                    'type' => InvoiceType::CreditNote,
                    'related_invoice_id' => $originalInvoice->id,
                    'provider' => $originalInvoice->provider,
                    'status' => InvoiceStatus::Pending,
                    'currency' => $originalInvoice->currency,
                    'payment_method' => $originalInvoice->payment_method,
                    'subtotal' => -$creditSubtotal,
                    'tax' => -$creditTax,
                    'total' => -$creditTotal,
                ]);

                $creditNote->items()->create([
                    'name' => __('billing.refund_credit_note_item_name'),
                    'quantity' => 1,
                    'unit' => __('billing.invoice_item_unit_piece'),
                    'unit_price' => -$creditTotal,
                    'unit_price_type' => 'gross',
                    'vat_rate' => $vatRate,
                    'net_amount' => -$creditSubtotal,
                    'gross_amount' => -$creditTotal,
                ]);

                return $creditNote;
            });
        } catch (UniqueConstraintViolationException) {
            // Verseny-helyzet: időközben egy másik folyamat már létrehozta ugyanezzel
            // az idempotency_key-jel - az ő eredményét adjuk vissza, nem duplikálunk.
            return Invoice::on($connection)->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    /**
     * A "pending" RÉSZLEGES helyesbítő (credit note) Invoice tényleges
     * kiállítása a providernél - lásd createPendingPartialCreditNote()
     * docblockja a két-fázisú indoklásért. Idempotens: ha a credit note
     * már nem "pending", no-op.
     *
     * Ugyanaz a lock + "provider_invoice_id azonnali mentése" védelem, mint
     * issueInvoice()-nál: a Billingo create-modification-document hívása
     * NEM kap idempotency-kulcsot, tehát egy, a sikeres providerhívás
     * UTÁNI, DE a lokális update ELŐTTI hasalás esetén egy queue-retry
     * valódi, duplikált dokumentumot hozna létre Billingónál enélkül.
     */
    public function issuePartialCreditNote(Invoice $creditNote): Invoice
    {
        if ($creditNote->status !== InvoiceStatus::Pending) {
            return $creditNote;
        }

        if (! $this->provider instanceof InvoicePartialCreditNoteProvider) {
            throw new LogicException(
                __('billing.errors.partial_credit_note_unsupported_provider', ['provider' => $creditNote->provider])
            );
        }

        $lock = Cache::lock("invoice_partial_credit_issue:{$creditNote->id}", 300);

        if (! $lock->get()) {
            return $creditNote->fresh();
        }

        try {
            $creditNote = $creditNote->fresh();

            if ($creditNote->status !== InvoiceStatus::Pending) {
                return $creditNote;
            }

            $originalInvoice = Invoice::on($creditNote->getConnectionName())->findOrFail($creditNote->related_invoice_id);
            $item = $creditNote->items->first();

            if ($creditNote->provider_invoice_id) {
                $result = $this->provider->retrieveInvoice($creditNote->provider_invoice_id);
            } else {
                // Lásd createAtProvider(): egy korábbi, bizonytalan kimenetelű
                // kísérlet dokumentumát az eredeti számla ügyfelénél keressük.
                $result = null;

                if ($creditNote->provider_attempted_at !== null
                    && $originalInvoice->provider_customer_ref !== null
                    && $this->provider instanceof InvoiceRecoveryProvider) {
                    $result = $this->provider->findDocumentByReference($originalInvoice->provider_customer_ref, $creditNote->idempotency_key, $creditNote->provider_attempted_at);
                }

                if ($result === null) {
                    $creditNote->forceFill(['provider_attempted_at' => now()])->save();

                    $result = $this->provider->createPartialCreditNote(
                        $originalInvoice->provider_invoice_id,
                        [new InvoiceItemData(
                            name: $item->name,
                            quantity: (float) $item->quantity,
                            unit: $item->unit,
                            unitPrice: $item->unit_price,
                            unitPriceType: $item->unit_price_type,
                            tax: new TaxData($item->vat_rate),
                        )],
                        $creditNote->idempotency_key,
                    );
                }

                $creditNote->forceFill(['provider_invoice_id' => $result->providerInvoiceId])->save();
            }

            $creditNote->update([
                'provider_invoice_id' => $result->providerInvoiceId,
                'provider_status' => $result->providerStatus,
                'invoice_number' => $result->invoiceNumber,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
            ]);

            return $creditNote;
        } finally {
            $lock->release();
        }
    }

    private function buildCreateInvoiceData(Invoice $invoice, BillingAccount $billingAccount): CreateInvoiceData
    {
        $dueDays = (int) config('invoicing.due_days');
        // A Laravel órája (now()), hogy a tesztek időutazása is hasson rá.
        $now = now()->toDateTimeImmutable();
        $paymentMethod = InvoicePaymentMethod::from($invoice->payment_method ?? InvoicePaymentMethod::Other->value);

        // Egyetlen user-olvasás az email-fallbackhez és a nyelvhez is.
        // findCached(): csak megjelenítésre/nyelvválasztásra kell, nem
        // jogosultsági döntéshez - lásd User::findCached() docblockja. A
        // billing_account.user_id oszlopot (nem a ->user relációt) olvassuk,
        // hogy cache-találat esetén EGYÁLTALÁN ne fusson le a BelongsTo
        // lekérdezés.
        $user = $billingAccount->relationLoaded('user')
            ? $billingAccount->user
            : User::findCached($billingAccount->user_id);

        return new CreateInvoiceData(
            idempotencyKey: $invoice->idempotency_key,
            customer: new BillingCustomerData(
                name: $billingAccount->name,
                address: $billingAccount->billing_address,
                // A billing_account.email opcionális mező (BillingController::update()
                // validációja "nullable") - ha a user sosem töltötte ki külön a
                // számlázási profilján, essünk vissza a fiókja email címére, különben
                // a Billingo partner email nélkül jön létre, és a sendDocument() hívás
                // csendben (hiba nélkül) sehova nem küld semmit.
                emails: array_values(array_filter([$billingAccount->email ?: $user?->email])),
                taxNumber: $billingAccount->tax_number,
                knownProviderCustomerRef: $billingAccount->providerCustomerRef($invoice->provider),
            ),
            items: $invoice->items->map(fn ($item) => new InvoiceItemData(
                name: $item->name,
                quantity: (float) $item->quantity,
                unit: $item->unit,
                unitPrice: $item->unit_price,
                unitPriceType: $item->unit_price_type,
                tax: new TaxData($item->vat_rate),
                comment: $item->comment,
            ))->all(),
            currency: $invoice->currency,
            paymentMethod: $paymentMethod,
            // A teljesítés a fizetés napja (a provider a saját helyi idejében
            // formázza, lásd BillingoInvoiceProvider::localDate()), nem a
            // kiállításé: a számla késhet (Billingo-kiesés, újrapróbálás,
            // utólag pótolt számlázási adat). Korábban mindig a kiállítás
            // napja volt. Fizetési időpont nélkül (nem Stripe-fizetésről szóló
            // számla) marad a kiállítás napja.
            fulfillmentDate: $invoice->paid_at?->toDateTimeImmutable() ?? $now,
            dueDate: $now->modify("+{$dueDays} days"),
            // A vevő (User::$locale) nyelvén állítjuk ki a számlát, nem egy
            // fix config-értéken - a végső validálás/fallback (ha a user
            // nyelve provider-oldalon nem támogatott) a providerre tartozik
            // (lásd BillingoInvoiceProvider::resolveLanguage() - a domain
            // réteg itt szándékosan nem ismer Billingo-specifikus értékeket).
            language: $user?->locale ?? config('invoicing.language'),
            // Kártyás számla csak egy már beszedett Stripe-fizetésről készül
            // (lásd CreatePendingInvoiceJob) - korábban "fizetendő" állapotban,
            // határidővel ment ki.
            paid: $paymentMethod === InvoicePaymentMethod::Card,
        );
    }

    /**
     * @param  InvoiceItemData[]  $items
     * @return array{0: int, 1: int, 2: int} [subtotal, tax, total]
     */
    private function sumItems(array $items): array
    {
        $subtotal = 0;
        $tax = 0;
        $total = 0;

        foreach ($items as $item) {
            $amounts = $this->splitNetGross($item);
            $subtotal += $amounts['net'];
            $tax += $amounts['gross'] - $amounts['net'];
            $total += $amounts['gross'];
        }

        return [$subtotal, $tax, $total];
    }

    /**
     * @return array{net: int, gross: int}
     */
    private function splitNetGross(InvoiceItemData $item): array
    {
        $vatDecimal = $this->parseVatRate($item->tax->rate);
        $lineTotal = (int) round($item->quantity * $item->unitPrice);

        if ($item->unitPriceType === 'gross') {
            $gross = $lineTotal;
            $net = (int) round($lineTotal / (1 + $vatDecimal));
        } else {
            $net = $lineTotal;
            $gross = (int) round($lineTotal * (1 + $vatDecimal));
        }

        return ['net' => $net, 'gross' => $gross];
    }

    private function parseVatRate(string $rate): float
    {
        if (str_ends_with($rate, '%')) {
            return ((float) rtrim($rate, '%')) / 100;
        }

        // Mentességi kódok (pl. "AAM", "TAM") - a saját, tájékoztató jellegű
        // subtotal/tax bontásunkban 0%-ként kezeljük. A jogilag hiteles
        // összegeket a provider (Billingo) állítja elő a kiállított számlán.
        return 0.0;
    }
}
