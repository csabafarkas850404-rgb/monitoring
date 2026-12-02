<?php

namespace App\Services;

use App\DTOs\RefundContext;
use App\DTOs\RefundDecision;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\VoluntaryRefundOutcome;
use App\Jobs\CancelSubscriptionJob;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

/**
 * Önkéntes visszatérítés (Előfizetés oldal "Visszatérítés" gombja): a
 * felhasználó a jelenlegi számlázási időszak hátralévő, még fel nem használt
 * hányadának megfelelő összeget kapja vissza, majd az előfizetés azonnal (nem
 * az időszak végén) lezárul, mivel a hátralévő időért már visszakapta a pénzét.
 * A jogszabályi (EU 14 napos) elállás külön folyamat - lásd
 * WithdrawalRefundService.
 *
 * Az időszak minden kifizetése külön számít (lásd currentPeriodPayments()):
 * az időszak elején fizetett díj és a közben végrehajtott csomagváltások
 * időarányos különbözete (swapAndInvoice()). Mindegyik a saját Stripe-
 * számlája tételeinek időszakát fedi le (a megújító számla a teljes
 * időszakot, a csomagváltásé a váltástól az időszak végéig), és ennek a fel
 * nem használt arányában térül vissza, a saját PaymentIntentjéből. Az
 * összeg így a jelenlegi csomag árának hátralévő része. Korábban csak a
 * legutóbbi kifizetésből (latestPayment()) számolt: csomagváltás után ez
 * csak a különbözet volt, az időszak díjának hátralévő részét a user nem
 * kapta vissza.
 *
 * A Stripe-visszautalás mellé - ha a kifizetéshez egyáltalán készült számla -
 * helyesbítő számla is készül a providernél (InvoiceService::
 * dispatchRefundDocument()), kifizetésenként a saját számlájához: ha a
 * visszatérített összeg fedi az eredeti számla teljes összegét, teljes
 * sztornó, egyébként részleges helyesbítő számla, mindkettő aszinkron.
 *
 * Egy kifizetésre (payment_intent) legfeljebb egy önkiszolgáló visszatérítés
 * jár, három, egymást kiegészítő védelemmel:
 * 1. Userenkénti Cache::lock(): a dupla kattintás / két fül egyidejű kérése
 *    sorban fut, nem párhuzamosan látja mindkettő érvényesnek az előfizetést.
 * 2. Refund-sor ellenőrzése: ha az időszak bármelyik kifizetésére már volt
 *    visszatérítés (bármilyen okból, akár admin által), nincs újabb. Enélkül
 *    egy elhasalt cancelNow() után (az előfizetés érvényes marad) egy újabb
 *    kattintás ugyanazt az időszakot még egyszer visszatérítette volna - az
 *    összeg mindig a teljes kifizetésből számolódik, a korábbi visszatérítést
 *    nem vonja le.
 * 3. Stripe idempotency key a payment_intent alapján: ha a folyamat a
 *    visszautalás után, a Refund-sor mentése előtt állna le, a Stripe (24
 *    órán belül) nem hoz létre második visszatérítést.
 */
class VoluntaryRefundService
{
    public function __construct(
        private readonly RefundPolicyResolver $refundPolicyResolver,
        private readonly AbuseSignalService $abuseSignals,
        private readonly InvoiceService $invoiceService,
        private readonly PaymentRecordService $paymentRecordService,
    ) {}

    /**
     * Ennyi ideig tartjuk a zárat legfeljebb (ha a folyamat összeomlik,
     * magától feloldódik) - a Stripe-hívások (időszak, számlák,
     * visszautalások, lemondás) ennél jóval rövidebbek.
     */
    private const int LOCK_SECONDS = 120;

    /**
     * Ennyit vár a második, egyidejű kérés az elsőre - utána az már a
     * Refund-sort látja, és AlreadyRefunded-et ad.
     */
    private const int LOCK_WAIT_SECONDS = 15;

    /**
     * A számlák listázásakor ennyivel az időszak kezdete előtt is keresünk: a
     * megújító számla az időszak kezdetekor, az első az előfizetés
     * létrejöttekor készül, pár másodperc eltéréssel. Hogy egy számla az
     * időszakhoz tartozik-e, a tételei időszaka dönti el.
     */
    private const int PERIOD_INVOICE_LOOKBACK_SECONDS = 86400;

    public function refundCurrentPeriod(User $user): VoluntaryRefundOutcome
    {
        try {
            return Cache::lock('voluntary_refund:'.$user->id, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, fn (): VoluntaryRefundOutcome => $this->refundCurrentPeriodWhileLocked($user));
        } catch (LockTimeoutException) {
            return VoluntaryRefundOutcome::InProgress;
        }
    }

    private function refundCurrentPeriodWhileLocked(User $user): VoluntaryRefundOutcome
    {
        $subscription = $user->subscription('default');

        // Ugyanezzel az e-mail-címmel vagy kártyával korábban törölt,
        // vásárlással rendelkező fiók után a megőrzési időn belül nincs újabb
        // önkiszolgáló visszatérítés - lásd AbuseSignalService.
        if (config('abuse-blocklist.deny_repeat_refund') && $this->abuseSignals->repeatPurchaseSignalKinds($user) !== []) {
            return VoluntaryRefundOutcome::RepeatPurchaseBlocked;
        }

        if (! $subscription || ! $subscription->valid()) {
            return VoluntaryRefundOutcome::NoActiveSubscription;
        }

        try {
            $periodStart = $subscription->currentPeriodStart();
            $payments = $periodStart ? $this->currentPeriodPayments($subscription->stripe_id, $periodStart) : [];
        } catch (ApiErrorException $e) {
            report($e);

            return VoluntaryRefundOutcome::CalculationFailed;
        }

        if ($payments === []) {
            return VoluntaryRefundOutcome::CalculationFailed;
        }

        if (Refund::whereIn('stripe_payment_intent_id', array_column($payments, 'payment_intent_id'))->exists()) {
            return VoluntaryRefundOutcome::AlreadyRefunded;
        }

        $now = now();
        [$jurisdictionCountry, $jurisdictionState] = $this->refundPolicyResolver->jurisdictionOf($user);

        // Ez a self-service gomb MINDIG az önkéntes (goodwill) policy-t
        // futtatja - lásd /admin/docs/refund-policy "DefaultRefundPolicy".
        $policy = $this->refundPolicyResolver->resolve($jurisdictionCountry, $jurisdictionState, RefundReason::Goodwill);
        $refundable = [];

        foreach ($payments as $payment) {
            $decision = $policy->calculate(new RefundContext(
                reason: RefundReason::Goodwill,
                paidAmountMinor: $payment['amount'],
                currency: $payment['currency'],
                periodStart: $payment['covered_from'],
                periodEnd: $payment['covered_until'],
                now: $now,
                countryCode: $jurisdictionCountry,
                stateCode: $jurisdictionState,
            ));

            if ($decision->eligible && $decision->amountMinor > 0) {
                $refundable[] = [$payment, $decision];
            }
        }

        if ($refundable === []) {
            return VoluntaryRefundOutcome::NothingToRefund;
        }

        $refundedAny = false;
        $failedPayments = [];

        foreach ($refundable as [$payment, $decision]) {
            try {
                $stripeRefund = Cashier::stripe()->refunds->create(
                    [
                        'payment_intent' => $payment['payment_intent_id'],
                        'amount' => $decision->amountMinor,
                    ],
                    ['idempotency_key' => 'voluntary_refund:'.$payment['payment_intent_id']],
                );
            } catch (ApiErrorException $e) {
                report($e);
                $failedPayments[] = $payment['payment_intent_id'].' ('.$decision->amountMinor.' '.$payment['currency'].')';

                continue;
            }

            $refundedAny = true;

            // Rögtön a visszautalás után: a Refund-sor zárja ki az ismételt
            // visszatérítést (lásd az osztály docblockját).
            $this->recordRefund($user, $subscription->stripe_id, $payment, $decision, $stripeRefund->id, $jurisdictionCountry, $now);
        }

        if (! $refundedAny) {
            return VoluntaryRefundOutcome::StripeRefundFailed;
        }

        // A pénz egy része visszament, a többi nem: a lemondás így is jár (a
        // hátralévő idő egy részéért már pénzt kapott), a hiányzó
        // visszautalást kézzel kell pótolni (Visszatérítések oldal) - egy
        // újabb kattintás a Refund-sor miatt már nem indítaná el.
        if ($failedPayments !== []) {
            report(new RuntimeException(
                "Önkéntes visszatérítés: a(z) #{$user->id} user előfizetésének ({$subscription->stripe_id}) egyes kifizetéseit nem sikerült visszautalni, kézzel kell pótolni: ".implode(', ', $failedPayments).'.'
            ));
        }

        $cancelFailed = false;

        // Jóváírás nélkül (noProrate()): a fel nem használt időt a fenti
        // visszautalás már kifizette. Korábban a cancelNow() alapból
        // időarányos Stripe-jóváírást is létrehozott, amit a user következő
        // számlája (pl. egy új előfizetés) még egyszer levont. Ha a lemondás
        // elhasal, a CancelSubscriptionJob újrapróbálja - különben a pénz
        // visszament, de az előfizetés a következő hónapban újra terhelne.
        try {
            $subscription->noProrate()->cancelNow();
        } catch (ApiErrorException $e) {
            report($e);
            $cancelFailed = true;
            CancelSubscriptionJob::dispatch($subscription->id);
        }

        return match (true) {
            $failedPayments !== [] => VoluntaryRefundOutcome::PartiallyRefunded,
            $cancelFailed => VoluntaryRefundOutcome::RefundedButCancelFailed,
            default => VoluntaryRefundOutcome::Refunded,
        };
    }

    /**
     * Az előfizetés jelenlegi időszakának kifizetései a kifizetett Stripe-
     * számlákból: az időszak díja és a közbeni csomagváltások különbözete.
     * Egy kifizetés a számlája tételeinek időszakát fedi le; az a számla,
     * amelynek a tételei az időszak kezdetéig véget érnek (pl. az előző
     * időszak utolsó napján történt csomagváltásé), nem tartozik ide. A
     * PaymentIntent nélküli (pl. a Dashboardon kézzel kifizetettnek jelölt)
     * kifizetés nem téríthető vissza a Stripe-on, kimarad.
     *
     * Egy időszakhoz legfeljebb néhány számla tartozik (a csomagváltás csak
     * felfelé lehetséges), a 100-as lap bőven elég.
     *
     * @return list<array{payment_intent_id: string, amount: int, currency: string, covered_from: CarbonInterface, covered_until: CarbonInterface}>
     *
     * @throws ApiErrorException
     */
    private function currentPeriodPayments(string $stripeSubscriptionId, CarbonInterface $periodStart): array
    {
        $invoices = Cashier::stripe()->invoices->all([
            'subscription' => $stripeSubscriptionId,
            'status' => 'paid',
            'created' => ['gte' => $periodStart->getTimestamp() - self::PERIOD_INVOICE_LOOKBACK_SECONDS],
            'limit' => 100,
            'expand' => ['data.payments'],
        ]);

        $payments = [];

        foreach ($invoices->data as $stripeInvoice) {
            $invoice = $stripeInvoice->toArray();
            $periods = array_filter(
                array_column($invoice['lines']['data'] ?? [], 'period'),
                fn (mixed $period): bool => isset($period['start'], $period['end']),
            );

            if ($periods === []) {
                continue;
            }

            $coveredFrom = min(array_column($periods, 'start'));
            $coveredUntil = max(array_column($periods, 'end'));

            if ($coveredUntil <= $periodStart->getTimestamp()) {
                continue;
            }

            foreach ($invoice['payments']['data'] ?? [] as $invoicePayment) {
                // Kibontott (expand) PaymentIntentnél tömb, egyébként az azonosítója.
                $paymentIntent = $invoicePayment['payment']['payment_intent'] ?? null;
                $paymentIntentId = is_array($paymentIntent) ? ($paymentIntent['id'] ?? null) : $paymentIntent;
                $amount = (int) ($invoicePayment['amount_paid'] ?? 0);

                if (($invoicePayment['status'] ?? null) !== 'paid' || ! is_string($paymentIntentId) || $paymentIntentId === '' || $amount <= 0) {
                    continue;
                }

                $payments[] = [
                    'payment_intent_id' => $paymentIntentId,
                    'amount' => $amount,
                    'currency' => (string) ($invoice['currency'] ?? 'huf'),
                    'covered_from' => CarbonImmutable::createFromTimestamp((int) $coveredFrom),
                    'covered_until' => CarbonImmutable::createFromTimestamp((int) $coveredUntil),
                ];
            }
        }

        return $payments;
    }

    /**
     * Egy visszautalt kifizetés könyvelése: Refund-sor, helyesbítő számla és
     * fizetési napló. A pénz már visszament, ezért minden lépés best-effort
     * (report()): egy napló- vagy számlázási hiba nem fordíthatja vissza a
     * visszautalást, és nem akaszthatja meg a többi kifizetését.
     *
     * @param  array{payment_intent_id: string, amount: int, currency: string, covered_from: CarbonInterface, covered_until: CarbonInterface}  $payment
     */
    private function recordRefund(
        User $user,
        string $stripeSubscriptionId,
        array $payment,
        RefundDecision $decision,
        string $stripeRefundId,
        ?string $jurisdictionCountry,
        CarbonInterface $requestedAt,
    ): void {
        $originalInvoice = null;

        // Csak már kiállított számla helyesbíthető. Ha a kifizetés számlája még
        // nincs kiállítva (vagy nincs is), a Refund-sor invoice_id nélkül jön
        // létre, és a helyesbítés a számla kiállításakor indul (lásd
        // InvoiceService::documentDeferredRefunds()). Korábban ilyenkor
        // elmaradt, a számla pedig utána a teljes összegről ment ki.
        try {
            $originalInvoice = Invoice::where('stripe_payment_intent_id', $payment['payment_intent_id'])
                ->where('type', InvoiceType::Invoice)
                ->first();

            if ($originalInvoice !== null && ! $this->invoiceService->isDocumentable($originalInvoice)) {
                $originalInvoice = null;
            }
        } catch (Exception $e) {
            report($e);
        }

        // Strukturált audit-rekord (lásd /admin/docs/refund-policy 6. szakasz) -
        // KÜLÖN a lenti, szabad-formátumú PaymentRecordService naplótól.
        try {
            Refund::create([
                'user_id' => $user->id,
                'invoice_id' => $originalInvoice?->id,
                'stripe_subscription_id' => $stripeSubscriptionId,
                'stripe_payment_intent_id' => $payment['payment_intent_id'],
                'provider' => 'stripe',
                'provider_refund_id' => $stripeRefundId,
                'jurisdiction_country' => $jurisdictionCountry,
                'jurisdiction_region' => $jurisdictionCountry ? (LegalCountry::getRegionsForCountries()[$jurisdictionCountry] ?? null) : null,
                'reason' => $decision->reason,
                'rule_code' => $decision->ruleCode,
                'amount' => $decision->amountMinor,
                'currency' => $payment['currency'],
                'status' => 'processed',
                'requested_at' => $requestedAt,
                'processed_at' => now(),
            ]);
        } catch (Exception $e) {
            report($e);
        }

        try {
            if ($originalInvoice) {
                $this->invoiceService->dispatchRefundDocument(
                    $originalInvoice,
                    $decision->amountMinor,
                    'stripe_refund:'.$stripeRefundId,
                    __('billing.credit_note_reason_voluntary_refund'),
                );
            }
        } catch (Exception $e) {
            report($e);
        }

        try {
            $this->paymentRecordService->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_REFUND, PaymentRecordService::STATUS_REFUNDED, [
                'stripe_subscription_id' => $stripeSubscriptionId,
                'stripe_customer_id' => $user->stripe_id,
                'stripe_payment_intent_id' => $payment['payment_intent_id'],
                'amount' => $decision->amountMinor,
                'currency' => $payment['currency'],
            ]);
        } catch (Exception $e) {
            report($e);
        }
    }
}
