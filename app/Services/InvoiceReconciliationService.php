<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Jobs\ArchiveInvoicePdfJob;
use App\Jobs\CancelInvoiceJob;
use App\Jobs\CreateInvoiceJob;
use App\Jobs\CreatePartialCreditNoteJob;
use App\Jobs\SendInvoiceJob;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\Refund;
use App\Support\DynamoDayBuckets;
use App\Support\DynamoDbPaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Egyezteti a Stripe-nál sikeresen lezajlott fizetéseket a helyi számla-
 * állapottal - lásd /admin/docs/invoicing 12.1 pont: a webhook-kezelő
 * (App\Http\Controllers\StripeWebhookController) MINDEN saját (számla-
 * kiállítás, PDF-archiválás, kiküldés, sztornó) hibáját elnyeli és 200-at ad
 * vissza Stripe-nak (szándékosan, hogy ne generáljon felesleges Stripe-
 * retry-kat egy csak-naplózási hibából) - ez viszont azt jelenti, hogy egy
 * SIKERES fizetéshez tartozó számla kiállítása/archiválása/kiküldése/sztornója
 * csendben, véglegesen elmaradhat, és eddig semmi nem vette ezt észre. Ezt a
 * szolgáltatást az App\Console\Commands\ReconcileInvoicesCommand (ütemezve
 * naponta) és egy admin nézet is használja.
 *
 * Az autoFix() metódus mindegyik kategóriát (az orphaned_payments kivételével
 * - lásd ott a docblockot) automatikusan újrapróbálja, MIELŐTT bármi az
 * adminhoz kerülne - a jobok maguk idempotensek (lásd a docblockjaikat),
 * tehát az újrapróbálás biztonságos akkor is, ha időközben egy másik
 * folyamat (pl. az eredeti queue-retry) is ugyanazon dolgozik.
 */
class InvoiceReconciliationService
{
    /**
     * A CreateInvoiceJob véglegesen elhasalt (Billingo hiba) - a fizetés
     * megtörtént, de a számla sosem lett kiállítva, és eddig semmi nem
     * olvasta vissza ezt az állapotot.
     *
     * `type=Invoice`-ra szűkítve: egy RÉSZLEGES helyesbítő (credit note) sor
     * is lehet "failed" (lásd CreatePartialCreditNoteJob), de azt külön, a
     * failedPartialCreditNotes() adja vissza, mert más jobbal (nem
     * CreateInvoiceJob-bal) kell újrapróbálni - lásd retryFailedInvoices().
     */
    public function failedInvoices(): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->where('status', InvoiceStatus::Failed)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * "pending" állapotban ragadt számlák - vagy a CreateInvoiceJob sosem
     * lett dispatch-elve (pl. a queueInvoiceForPayment() a dispatch ELŐTT
     * dobott hibát), vagy a queue worker nem dolgozza fel a jobot (ez a
     * projektben korábban ténylegesen elő is fordult más queue-knál).
     *
     * `type=Invoice`-ra szűkítve - lásd failedInvoices() docblockja, ugyanaz
     * az indoklás (a részleges credit note-ok stuckPendingPartialCreditNotes()-ban vannak).
     */
    public function stuckPendingInvoices(int $hoursThreshold = 2): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->where('status', InvoiceStatus::Pending)
            ->where('created_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Kiállított, de a saját archívumunkba (ArchiveInvoicePdfJob) sosem
     * lementett számlák - jogi megőrzési kötelezettség (8 év) a providertől
     * FÜGGETLEN másolatra, ha ez elmarad, csak a providernél (Billingo)
     * lévő, a mi kontrollunkon kívül eső példány marad.
     */
    public function unarchivedInvoices(int $hoursThreshold = 2): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereNull('pdf_path')
            ->where('issued_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->orderBy('issued_at')
            ->get();
    }

    /**
     * Kiállított, de a vevőnek sosem kiküldött számlák (SendInvoiceJob
     * sikeres futása Sent-re állítja a státuszt - ha ez sosem történt meg,
     * a vevő valószínűleg soha nem kapta kézhez a számláját).
     */
    public function unsentInvoices(int $hoursThreshold = 2): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->where('status', InvoiceStatus::Issued)
            ->where('issued_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->orderBy('issued_at')
            ->get();
    }

    /**
     * A CancelInvoiceJob véglegesen elhasalt - lásd a job docblockját, ez a
     * mező eddig nem is létezett, a sztornó-kísérlet kívülről láthatatlanul
     * hasalt el.
     */
    public function failedCancellations(): Collection
    {
        return Invoice::with('billingAccount.user')
            ->whereNotNull('cancellation_failed_at')
            ->orderByDesc('cancellation_failed_at')
            ->get();
    }

    /**
     * A SendInvoiceJob véglegesen elhasalt (lásd a job docblockját) - ez a
     * mező eddig nem is létezett, ezt az unsentInvoices() időküszöbös
     * heurisztikája nem tudja megkülönböztetni attól az esettől, amikor a
     * kiküldés még csak folyamatban/retry alatt van.
     */
    public function failedSends(): Collection
    {
        return Invoice::with('billingAccount.user')
            ->whereNotNull('send_failed_at')
            ->orderByDesc('send_failed_at')
            ->get();
    }

    /**
     * A CreatePartialCreditNoteJob véglegesen elhasalt (Billingo hiba) egy
     * RÉSZLEGES helyesbítő számlánál - lásd InvoiceService::
     * createPendingPartialCreditNote() docblockja: minden részleges
     * helyesbítésnek saját, önálló credit-note Invoice sora van (nem az
     * eredeti számlán tárolt mező), ezért ez `type=CreditNote` +
     * `status=Failed` alapján azonosítható (a TELJES sztornó credit
     * note-ja sosem "failed", mert az csak sikeres providerhívás UTÁN jön
     * létre, lásd cancelInvoice()).
     */
    public function failedPartialCreditNotes(): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::CreditNote)
            ->where('status', InvoiceStatus::Failed)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * "pending" állapotban ragadt RÉSZLEGES helyesbítő számlák - lásd
     * failedPartialCreditNotes() docblockja ugyanerről a megkülönböztetésről.
     */
    public function stuckPendingPartialCreditNotes(int $hoursThreshold = 2): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::CreditNote)
            ->where('status', InvoiceStatus::Pending)
            ->where('created_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Visszautalt összeg, aminek a helyesbítése nem indult el (Refund-sor
     * invoice_id nélkül, lásd App\Models\Refund docblockja): a visszatérítés
     * idején a kifizetésnek még nem volt kiállított számlája. A számla
     * kiállítása (CreateInvoiceJob) ezt rendszerint pótolja - ami ennél
     * tovább így marad, azt az autoFix() újrapróbálja, és ha a kifizetésnek
     * továbbra sincs kiállított számlája, az adminnak jelezzük: a pénz
     * visszament, a számla viszont (ha később kimegy) a teljes összegről szól.
     *
     * @return Collection<int, Refund>
     */
    public function undocumentedRefunds(int $hoursThreshold = 2): Collection
    {
        return Refund::with('user')
            ->whereNull('invoice_id')
            ->whereNotNull('provider_refund_id')
            ->whereNotNull('stripe_payment_intent_id')
            ->where('status', 'processed')
            ->where('created_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Utólag meghiúsult visszatérítés (Stripe `refund.failed`): a helyesbítő
     * számla már kiment, a pénz viszont nem ment vissza a vevőnek. Nem
     * javítható automatikusan: az admin a pénzt másképp (pl. banki
     * átutalással) visszaküldi, vagy a helyesbítőt egyezteti a könyvelővel,
     * majd átnézettnek jelöli (status: failed_reviewed).
     *
     * @return Collection<int, Refund>
     */
    public function failedRefunds(): Collection
    {
        return Refund::with('user')
            ->where('status', 'failed')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Kiállított számla, amelynek a providernél (Billingo) ténylegesen
     * kiállított végösszege (provider_total) eltér a saját total-tól - ez
     * utóbbi a Stripe-on beszedett összeg (lásd CreatePendingInvoiceJob). Pl.
     * egy tört forintos terhelés (Stripe Tax adó nélküli áron), amit a
     * Billingo egész forintra kerekít. Nem javítható automatikusan:
     * sztornó és új számla kell, a könyvelővel egyeztetve.
     *
     * A provider_total nélküli sorokat (régebbi számla, vagy a provider nem
     * adja vissza) nem vizsgálja.
     *
     * @return Collection<int, Invoice>
     */
    public function amountMismatches(): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereNotNull('provider_total')
            ->whereColumn('provider_total', '!=', 'total')
            ->where('issued_at', '>=', Carbon::now()->subDays($this->reportWindowDays()))
            ->orderByDesc('issued_at')
            ->get()
            ->each(fn (Invoice $invoice) => $invoice->setAttribute(
                'amount_mismatch_detail',
                sprintf('%s: %d, %s: %d (%s)', 'Stripe', $invoice->total, $invoice->provider, $invoice->provider_total, $invoice->currency),
            ));
    }

    /**
     * Kiállított számla, amelynek számlázási országát (tax_country - ebből
     * készült az áfakulcs) egyik független bizonyíték sem erősíti meg: sem a
     * kártyát kibocsátó bank országa (card_country), sem a vásárláskori kérés
     * országa (ip_country). EU-s elektronikus szolgáltatásnál a vevő helyét
     * alá kell támasztani, a számlázási címet viszont a vevő maga adja meg -
     * ha az nem a valós ország, a számlán rossz az áfakulcs. Nem javítható
     * automatikusan: az admin átnézi, és vagy sztornó + új számla kell (a
     * vevő a /billing címét javítja), vagy rendben van (pl. külföldi kártya,
     * utazás közbeni vásárlás), és átnézettnek jelöli.
     *
     * Az átnézett jelölés a vevő ugyanazon ország- és kártya-ország-párosára
     * a későbbi számlákra is érvényes (különben egy átnézett eset minden
     * megújításkor újra megjelenne). A friss (2 óránál fiatalabb) számla még
     * nem jelenik meg: a kártya országát a RecordInvoiceCardCountryJob utólag
     * írja rá. A bizonyíték nélküli (régebbi) sorokat nem vizsgálja.
     *
     * @return Collection<int, Invoice>
     */
    public function locationEvidenceMismatches(int $hoursThreshold = 2): Collection
    {
        return Invoice::with('billingAccount.user')
            ->where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereNotNull('tax_country')
            ->whereNull('location_evidence_reviewed_at')
            ->where('issued_at', '>=', Carbon::now()->subDays($this->reportWindowDays()))
            ->where('created_at', '<', Carbon::now()->subHours($hoursThreshold))
            ->where(fn ($query) => $query->whereNull('card_country')->orWhereColumn('card_country', '!=', 'tax_country'))
            ->where(fn ($query) => $query->whereNull('ip_country')->orWhereColumn('ip_country', '!=', 'tax_country'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('invoices as reviewed')
                ->whereColumn('reviewed.billing_account_id', 'invoices.billing_account_id')
                ->whereColumn('reviewed.tax_country', 'invoices.tax_country')
                ->whereNotNull('reviewed.location_evidence_reviewed_at')
                ->where(fn ($query) => $query->whereColumn('reviewed.card_country', 'invoices.card_country')
                    ->orWhere(fn ($query) => $query->whereNull('reviewed.card_country')->whereNull('invoices.card_country'))))
            ->orderByDesc('issued_at')
            ->get()
            ->each(fn (Invoice $invoice) => $invoice->setAttribute(
                'location_evidence_detail',
                __('admin.reconciliation.location_evidence_detail', [
                    'billing' => $invoice->tax_country,
                    'card' => $invoice->card_country ?? '-',
                    'ip' => $invoice->ip_country ?? '-',
                ]),
            ));
    }

    /**
     * Ennyi napra visszamenőleg keresi az egyeztetés a számla nélküli
     * fizetéseket és az összegeltéréseket. Korábban 48 óra volt: napi
     * futásnál egy számla nélküli fizetés legfeljebb kétszer jelent meg,
     * utána soha többé, akkor sem, ha senki nem rendezte.
     */
    private function reportWindowDays(): int
    {
        return max(1, (int) config('invoicing.reconciliation.report_window_days', 30));
    }

    /**
     * A LEGSÚLYOSABB eset: a Stripe-nál ténylegesen sikeresen lezajlott
     * fizetéshez (DynamoDB payments napló, lásd PaymentRecordService)
     * EGYÁLTALÁN nincs helyi Invoice sor - ezt a fenti négy ellenőrzés egyike
     * sem kapja el, mert azok mind egy MEGLÉVŐ Invoice sorból indulnak ki.
     * Ez akkor fordulhat elő, ha a webhook-kezelőben maga a
     * queueInvoiceForPayment() hívás dobott hibát MÉG a Pending Invoice
     * létrehozása előtt (pl. BillingAccount::firstOrCreate elhasal) - a
     * StripeWebhookController ezt is elnyeli és 200-at ad Stripe-nak, tehát
     * Stripe soha nem próbálja újra.
     *
     * Csak a legutóbbi $hoursWindow órában (alapból reportWindowDays())
     * lezajlott fizetéseket nézi, a
     * day_bucket GSI-n naponkénti Query-vel (lásd App\Support\DynamoDayBuckets) -
     * korábban ez egy teljes táblás Scan volt (a payments tábla partíciós
     * kulcsa user_id), aminek a költsége az időablaktól függetlenül a tábla
     * TELJES méretével nőtt.
     *
     * @return list<array{user_id: int, stripe_payment_intent_id: string, type: string, amount: mixed, created_at: string}>
     */
    public function orphanedPayments(?int $hoursWindow = null): array
    {
        $hoursWindow ??= $this->reportWindowDays() * 24;

        $invoiceableTypes = [
            PaymentRecordService::TYPE_ONE_TIME,
            PaymentRecordService::TYPE_SUBSCRIPTION,
            PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL,
            PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
        ];

        $cutoff = Carbon::now()->subHours($hoursWindow);
        // A payments range kulcsa (id) egy SortableId: 13 jegyű, nullákkal
        // kitöltött epoch ms + '#' + uuid - az időablak így a GSI range
        // kulcsán KEY condition-ként szűrhető.
        $cutoffId = sprintf('%013d', $cutoff->valueOf());
        $client = DynamoPaymentRecord::getDynamoDbClientService()->getClient();
        $table = (new DynamoPaymentRecord)->getTable();

        $succeededPayments = [];

        foreach (DynamoDayBuckets::between($cutoff, Carbon::now()) as $dayBucket) {
            $params = [
                'TableName' => $table,
                'IndexName' => 'day_bucket-index',
                'KeyConditionExpression' => 'day_bucket = :bucket AND id >= :cutoff',
                'FilterExpression' => '#status = :succeeded AND #type IN (:t0, :t1, :t2, :t3) AND attribute_exists(stripe_payment_intent_id)',
                'ExpressionAttributeNames' => [
                    '#status' => 'status',
                    '#type' => 'type',
                ],
                'ExpressionAttributeValues' => [
                    ':bucket' => ['S' => $dayBucket],
                    ':cutoff' => ['S' => $cutoffId],
                    ':succeeded' => ['S' => PaymentRecordService::STATUS_SUCCEEDED],
                    ':t0' => ['S' => $invoiceableTypes[0]],
                    ':t1' => ['S' => $invoiceableTypes[1]],
                    ':t2' => ['S' => $invoiceableTypes[2]],
                    ':t3' => ['S' => $invoiceableTypes[3]],
                ],
            ];

            foreach (DynamoDbPaginator::each($client, 'query', $params) as $item) {
                $succeededPayments[] = [
                    'user_id' => (int) ($item['user_id']['N'] ?? 0),
                    'stripe_payment_intent_id' => $item['stripe_payment_intent_id']['S'] ?? null,
                    'type' => $item['type']['S'] ?? null,
                    'amount' => $item['amount']['N'] ?? ($item['amount']['S'] ?? null),
                    'created_at' => $item['created_at']['S'] ?? null,
                ];
            }
        }

        if ($succeededPayments === []) {
            return [];
        }

        $paymentIntentIds = array_filter(array_column($succeededPayments, 'stripe_payment_intent_id'));
        $invoicedPaymentIntentIds = Invoice::whereIn('stripe_payment_intent_id', $paymentIntentIds)
            ->pluck('stripe_payment_intent_id')
            ->all();

        return array_values(array_filter(
            $succeededPayments,
            fn (array $payment) => $payment['stripe_payment_intent_id'] && ! in_array($payment['stripe_payment_intent_id'], $invoicedPaymentIntentIds, true)
        ));
    }

    /**
     * Az összes ellenőrzést PONTOSAN egyszer futtatja le (az orphanedPayments()
     * több DynamoDB Query, ezt nem éri meg duplán, egyszer a
     * számláláshoz, egyszer a listázáshoz lefuttatni) - a hívó (parancs,
     * admin nézet) ebből az egy eredményből számol mind darabszámot, mind
     * listát.
     *
     * A Stripe-oldali kategóriák (stripe_*) az utolsó napi futás eredményét
     * olvassák a cache-ből - a Stripe-ot csak a refreshStripeChecks() hívja.
     *
     * @return array{failed_invoices: Collection, stuck_pending: Collection, unarchived: Collection, unsent: Collection, failed_cancellations: Collection, failed_sends: Collection, failed_partial_credit_notes: Collection, stuck_pending_partial_credit_notes: Collection, undocumented_refunds: Collection, failed_refunds: Collection, amount_mismatches: Collection, location_evidence_mismatches: Collection, orphaned_payments: list<array>, stripe_unrecorded_charges: list<array>, stripe_refund_mismatches: list<array>, stripe_check_errors: list<string>, stripe_checked_at: string|null}
     */
    public function reconcile(): array
    {
        $orphanedPayments = $this->orphanedPayments();
        $stripe = app(StripeLedgerReconciliationService::class)->latest();
        $orphanedPaymentIntents = array_column($orphanedPayments, 'stripe_payment_intent_id');

        return [
            'failed_invoices' => $this->failedInvoices(),
            'stuck_pending' => $this->stuckPendingInvoices(),
            'unarchived' => $this->unarchivedInvoices(),
            'unsent' => $this->unsentInvoices(),
            'failed_cancellations' => $this->failedCancellations(),
            'failed_sends' => $this->failedSends(),
            'failed_partial_credit_notes' => $this->failedPartialCreditNotes(),
            'stuck_pending_partial_credit_notes' => $this->stuckPendingPartialCreditNotes(),
            'undocumented_refunds' => $this->undocumentedRefunds(),
            'failed_refunds' => $this->failedRefunds(),
            'amount_mismatches' => $this->amountMismatches(),
            'location_evidence_mismatches' => $this->locationEvidenceMismatches(),
            'orphaned_payments' => $orphanedPayments,
            // A számla nélküli fizetést, amit az orphaned_payments már jelez, nem sorolja kétszer.
            'stripe_unrecorded_charges' => array_values(array_filter(
                $stripe['unrecorded_charges'],
                fn (array $charge): bool => ! in_array($charge['payment_intent'], $orphanedPaymentIntents, true),
            )),
            'stripe_refund_mismatches' => $stripe['refund_mismatches'],
            'stripe_check_errors' => $stripe['errors'],
            'stripe_checked_at' => $stripe['ran_at'],
        ];
    }

    /**
     * A Stripe-oldali egyeztetés (lásd StripeLedgerReconciliationService)
     * lefuttatása és az eredmény eltárolása - a napi parancs hívja egyszer, a
     * reconcile() hívásai előtt.
     */
    public function refreshStripeChecks(): void
    {
        app(StripeLedgerReconciliationService::class)->refresh();
    }

    public function hasIssues(array $reconcileResult): bool
    {
        return $this->issueCount($reconcileResult) > 0;
    }

    /**
     * A reconcile() eredményében szereplő eltérések összes száma. A
     * 'stripe_checked_at' kulcs nem eltéréslista (az utolsó Stripe-oldali
     * ellenőrzés időpontja, string|null), ezért kimarad az összegzésből.
     *
     * @param  array<string, Collection|array|string|null>  $reconcileResult
     */
    public function issueCount(array $reconcileResult): int
    {
        $count = 0;

        foreach ($reconcileResult as $key => $entries) {
            if ($key === 'stripe_checked_at') {
                continue;
            }

            $count += $entries instanceof Collection ? $entries->count() : count($entries);
        }

        return $count;
    }

    /**
     * A reconcile() eredményét véve automatikusan újrapróbálja mindazt, ami
     * biztonságosan (idempotensen) újrapróbálható a meglévő jobokkal - a
     * jobok maguk aszinkronok, tehát ez a hívás csak DISPATCH-eli őket, nem
     * várja meg a lefutásukat (lásd App\Console\Commands\
     * ReconcileInvoicesCommand, ami egy rövid, korlátozott várakozással ad
     * nekik esélyt lefutni, mielőtt eldönti, mi maradt admin-figyelmet
     * igénylő).
     *
     * A "sikertelen számla-kiállítás" (failed_invoices) és "sikertelen
     * sztornó" (failed_cancellations) esetén a kiváltó ok lehet PERMANENS
     * (pl. hibás adószám-formátum) - ilyenkor az újrapróbálkozás ugyanazzal
     * a hibával fog újra elhasalni. Ez SZÁNDÉKOS: az újrapróbálás önmagában
     * ártalmatlan (a lock/idempotencia-védelem miatt nem duplikál, lásd
     * InvoiceService), és naponta legfeljebb egyszer fut le (nem "spammeli"
     * a providert) - cserébe, ha a mögöttes adatot időközben valaki
     * kijavította, a számla admin-beavatkozás NÉLKÜL, magától rendbe jön a
     * következő napi futáskor.
     *
     * Az orphaned_payments (sikeres fizetés, egyáltalán nincs hozzá helyi
     * Invoice sor) SZÁNDÉKOSAN NINCS automatizálva: ehhez a hiányzó számlát
     * a DynamoDB payment-rekordból kellene utólag rekonstruálni (tétel-
     * leírás, ÁFA-kulcs stb.), ami egy VALÓS pénzügyi dokumentum automatikus
     * előállítását jelentené egy már eleve rendellenes eset alapján - ez
     * emberi átvizsgálást igényel, nem "programozással megoldható" a szó
     * szoros értelmében.
     *
     * @return array{failed_invoices: int, stuck_pending: int, unarchived: int, unsent: int, failed_cancellations: int, failed_sends: int, failed_partial_credit_notes: int, stuck_pending_partial_credit_notes: int, undocumented_refunds: int, failed_refunds: int, amount_mismatches: int, location_evidence_mismatches: int, orphaned_payments: int, stripe_unrecorded_charges: int, stripe_refund_mismatches: int, stripe_check_errors: int}
     *                                                                                                                                                                                                                                                                                                                                                                                                                                            kategóriánként az újrapróbálásra dispatch-elt bejegyzések száma
     */
    public function autoFix(array $reconcileResult): array
    {
        return [
            'failed_invoices' => $this->retryFailedInvoices($reconcileResult['failed_invoices']),
            'stuck_pending' => $this->retryStuckPending($reconcileResult['stuck_pending']),
            'unarchived' => $this->retryUnarchived($reconcileResult['unarchived']),
            'unsent' => $this->retryUnsent($reconcileResult['unsent']),
            'failed_cancellations' => $this->retryFailedCancellations($reconcileResult['failed_cancellations']),
            'failed_sends' => $this->retryFailedSends($reconcileResult['failed_sends']),
            'failed_partial_credit_notes' => $this->retryFailedPartialCreditNotes($reconcileResult['failed_partial_credit_notes']),
            'stuck_pending_partial_credit_notes' => $this->retryStuckPendingPartialCreditNotes($reconcileResult['stuck_pending_partial_credit_notes']),
            'undocumented_refunds' => $this->retryUndocumentedRefunds($reconcileResult['undocumented_refunds']),
            'failed_refunds' => 0,
            'amount_mismatches' => 0,
            'location_evidence_mismatches' => 0,
            'orphaned_payments' => 0,
            'stripe_unrecorded_charges' => 0,
            'stripe_refund_mismatches' => 0,
            'stripe_check_errors' => 0,
        ];
    }

    /**
     * A halasztott helyesbítések pótlása azoknál a visszatérítéseknél,
     * amelyek kifizetésének időközben lett kiállított számlája (lásd
     * InvoiceService::documentDeferredRefunds()). Kiállított számla nélkül
     * nincs mit tenni - ez marad az adminnak.
     *
     * @param  Collection<int, Refund>  $refunds
     */
    private function retryUndocumentedRefunds(Collection $refunds): int
    {
        $invoiceService = app(InvoiceService::class);
        $dispatched = 0;

        foreach ($refunds->pluck('stripe_payment_intent_id')->unique() as $paymentIntentId) {
            $invoice = Invoice::where('stripe_payment_intent_id', $paymentIntentId)
                ->where('type', InvoiceType::Invoice)
                ->first();

            if ($invoice === null) {
                continue;
            }

            try {
                $dispatched += $invoiceService->documentDeferredRefunds($invoice);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $dispatched;
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryFailedInvoices(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            $invoice->update(['status' => InvoiceStatus::Pending, 'failure_reason' => null]);
            CreateInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryStuckPending(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            CreateInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryUnarchived(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            ArchiveInvoicePdfJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryUnsent(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            SendInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryFailedCancellations(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            $invoice->update(['cancellation_failed_at' => null, 'cancellation_failure_reason' => null]);
            CancelInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryFailedSends(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            $invoice->update(['send_failed_at' => null, 'send_failure_reason' => null]);
            SendInvoiceJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryFailedPartialCreditNotes(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            $invoice->update(['status' => InvoiceStatus::Pending, 'failure_reason' => null]);
            CreatePartialCreditNoteJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }

    /** @param Collection<int, Invoice> $invoices */
    private function retryStuckPendingPartialCreditNotes(Collection $invoices): int
    {
        foreach ($invoices as $invoice) {
            CreatePartialCreditNoteJob::dispatch($invoice->id, $invoice->getConnectionName());
        }

        return $invoices->count();
    }
}
