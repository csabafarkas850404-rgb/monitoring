<?php

namespace App\Http\Controllers;

use App\Enums\AbuseSignalKind;
use App\Jobs\CreatePendingInvoiceJob;
use App\Jobs\DocumentExternalRefundsJob;
use App\Models\Refund;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Services\AbuseSignalService;
use App\Services\PaymentRecordService;
use App\Services\QrService;
use App\Services\VatRateResolver;
use App\Services\WithdrawalRefundService;
use App\Support\OpenCheckoutSession;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Laravel\Cashier\Subscription;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class StripeWebhookController extends CashierWebhookController
{
    /**
     * A kifizetett Stripe-számlák közül ezek kapnak fizetési rekordot és
     * számlát (invoice.payment_succeeded, billing_reason szerint): a megújítás
     * és a csomagváltás azonnal számlázott, időarányos különbözete (lásd
     * PaymentController::checkoutPlanWhileLocked(), swapAndInvoice()). A
     * kezdeti számlát (subscription_create) a checkout.session.completed
     * számlázza.
     */
    /**
     * Ezekben a környezetekben (lokál fejlesztés, PHPUnit, Dusk) a webhook
     * aláírás nélkül is feldolgozható - lásd handleWebhook().
     */
    private const array UNSIGNED_WEBHOOK_ENVIRONMENTS = ['local', 'testing', 'dusk.local'];

    private const array INVOICE_PAYMENT_TYPES = [
        'subscription_cycle' => PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL,
        'subscription_update' => PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
    ];

    public function __construct(
        private readonly PaymentRecordService $paymentRecordService,
        private readonly QrService $qrService,
        private readonly AbuseSignalService $abuseSignalService,
        private readonly VatRateResolver $vatRateResolver,
    ) {
        parent::__construct();
    }

    /**
     * Új előfizetés jött létre: a Cashier SQL-állapotkezelését változatlanul
     * hagyjuk (parent hívás), de a cache-elt csomagot (QrService::
     * forgetCachedPlan()) itt is töröljük, nem csak a frissüléskor - a Stripe
     * nem mindig küld utána customer.subscription.updated eseményt, és a
     * friss előfizető addig az "ingyenes" csomagot látná a cache lejártáig.
     */
    protected function handleCustomerSubscriptionCreated(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionCreated($payload);

        $subscription = $payload['data']['object'] ?? [];
        $user = $this->getUserByStripeId($subscription['customer'] ?? null);

        if ($user) {
            $this->qrService->forgetCachedPlan($user);
            $this->reportDuplicateSubscriptions($user, $subscription['metadata']['type'] ?? null);
        }

        return $response;
    }

    /**
     * Előfizetés létrejött/frissült (pl. csomagváltás, megújulás, vagy a
     * lemondás beütemezése cancel_at_period_end-del) - a Cashier saját (SQL)
     * állapotkezelését változatlanul hagyjuk (parent hívás), csak
     * kiegészítjük a QrService által cache-elt csomag (lásd QrService::
     * getPlanForUser() docblockja) törlésével, hogy a napi/havi QR-keret
     * azonnal a friss csomagot tükrözze, ne a régit a cache lejártáig.
     */
    protected function handleCustomerSubscriptionUpdated(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionUpdated($payload);

        $subscription = $payload['data']['object'] ?? [];
        $user = $this->getUserByStripeId($subscription['customer'] ?? null);

        if ($user) {
            $this->qrService->forgetCachedPlan($user);
            // Egy korábban nem érvényes (pl. past_due) előfizetés itt válik újra
            // érvényessé, ha a Stripe utólag beszedi a számláját - a dupla
            // előfizetés ekkor jön létre, nem a created eseménynél.
            $this->reportDuplicateSubscriptions($user, $subscription['metadata']['type'] ?? null);
        }

        return $response;
    }

    /**
     * Egyszeri fizetés vagy előfizetés Checkout Session-je lezárult.
     * A session metadata-jában elküldött payment_record_id/user_id alapján
     * közvetlenül (plusz lekérdezés nélkül) megtaláljuk a "pending" rekordot.
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        $session = $payload['data']['object'] ?? [];

        if (! ($session['metadata']['user_id'] ?? null) || ! ($session['metadata']['payment_record_id'] ?? null)) {
            return $this->successMethod();
        }

        $this->forgetOpenCheckoutSession($session);

        // Késleltetett fizetési módnál (pl. SEPA-terhelés, átutalás - a
        // Checkout a Stripe Dashboardon bekapcsolt módokat kínálja) a session
        // lezárul, de a pénz még nem érkezett meg ("unpaid"). A rekord ilyenkor
        // "pending" marad, számla nem megy: a fizetés kimenetelét a
        // checkout.session.async_payment_succeeded / _failed esemény hozza.
        // A hiányzó mezőt (régi tesztpayloadok, admin szimulátor) fizetettnek
        // vesszük, ahogy eddig.
        if (($session['payment_status'] ?? 'paid') === 'unpaid') {
            return $this->successMethod();
        }

        return $this->recordPaidCheckout($session, $this->eventTime($payload));
    }

    /**
     * Késleltetett fizetési mód (lásd handleCheckoutSessionCompleted()): a
     * pénz megérkezett - ugyanaz történik, mint egy azonnal fizetett
     * checkout lezárásakor.
     */
    protected function handleCheckoutSessionAsyncPaymentSucceeded(array $payload): Response
    {
        $session = $payload['data']['object'] ?? [];

        if (! ($session['metadata']['user_id'] ?? null) || ! ($session['metadata']['payment_record_id'] ?? null)) {
            return $this->successMethod();
        }

        return $this->recordPaidCheckout($session, $this->eventTime($payload));
    }

    /**
     * Késleltetett fizetési mód: a terhelés elbukott. A "pending" rekord
     * "failed" lesz. Előfizetésnél a Stripe külön invoice.payment_failed
     * eseményt is küld (felszólító levél), és az előfizetés állapotát a
     * customer.subscription.updated hozza - itt csak a rekordot zárjuk le.
     */
    protected function handleCheckoutSessionAsyncPaymentFailed(array $payload): Response
    {
        $session = $payload['data']['object'] ?? [];

        $userId = $session['metadata']['user_id'] ?? null;
        $paymentRecordId = $session['metadata']['payment_record_id'] ?? null;

        if (! $userId || ! $paymentRecordId) {
            return $this->successMethod();
        }

        try {
            $this->paymentRecordService->markFailedIfPending((int) $userId, $paymentRecordId);
        } catch (Throwable $e) {
            Log::error('Nem sikerült a sikertelen késleltetett fizetés pending rekordját lezárni.', [
                'exception' => $e,
                'user_id' => $userId,
                'payment_record_id' => $paymentRecordId,
            ]);

            throw $e;
        }

        return $this->successMethod();
    }

    /**
     * A kifizetett checkout lezárása: a rekord "succeeded", az azonnali
     * teljesítés visszaigazolása és a számla.
     *
     * @param  array<string, mixed>  $session
     * @param  CarbonInterface  $paidAt  a fizetés ideje: az esemény létrejötte (a Checkout
     *                                   Session-ön nincs külön fizetési időpont) - a számla
     *                                   teljesítési dátuma
     */
    private function recordPaidCheckout(array $session, CarbonInterface $paidAt): Response
    {
        $userId = $session['metadata']['user_id'];
        $paymentRecordId = $session['metadata']['payment_record_id'];
        $stripeInvoiceId = $session['invoice'] ?? null;

        // Előfizetésnél (subscription módú session) a payment_intent null, a
        // kifizetést az első számla hordozza - lásd paymentIntentIdForInvoice().
        // Minden nem idempotens lépés ELŐTT: egy Stripe-hiba után a webhook
        // újraküldése biztonságos.
        $paymentIntentId = $session['payment_intent']
            ?? ((int) ($session['amount_total'] ?? 0) > 0 ? $this->paymentIntentIdForInvoice($stripeInvoiceId) : null);

        $record = null;

        try {
            $record = $this->paymentRecordService->updateStatus((int) $userId, $paymentRecordId, PaymentRecordService::STATUS_SUCCEEDED, [
                'stripe_checkout_session_id' => $session['id'] ?? null,
                'stripe_invoice_id' => $stripeInvoiceId,
                'stripe_payment_intent_id' => $paymentIntentId,
                'stripe_subscription_id' => $session['subscription'] ?? null,
                'stripe_customer_id' => $session['customer'] ?? null,
                'amount' => $session['amount_total'] ?? null,
                'currency' => $session['currency'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::error('Nem sikerült a fizetési rekordot frissíteni a checkout.session.completed webhook alapján.', [
                'exception' => $e,
                'user_id' => $userId,
                'payment_record_id' => $paymentRecordId,
            ]);

            throw $e;
        }

        // A törlés előtt kifizetett, de csak utána feldolgozott fizetésről is
        // számla jár (a számlázási adat a törlés után is megmarad, lásd
        // AccountDeletionService) - ezért a törölt fiókot is keressük.
        if ($user = User::withTrashed()->find((int) $userId)) {
            // Az azonnali teljesítés kérésének visszaigazolása tartós adathordozón (csak ha a
            // fizetéskor rögzült kérés, lásd PaymentController::immediatePerformanceAttributes()).
            // A törölt fiók anonimizált címére nem megy levél.
            if ($record && ! $user->trashed()) {
                app(WithdrawalRefundService::class)->sendImmediatePerformanceConfirmation($user, $record);
            }

            $this->queueInvoiceForPayment(
                user: $user,
                idempotencyKey: 'stripe_checkout_session:'.($session['id'] ?? $paymentRecordId),
                amount: (int) ($session['amount_total'] ?? 0),
                // A Stripe kisbetűs pénznem-kódot ad vissza ("huf", "eur") - a
                // Billingo API (és a config('invoicing.currency') alapérték,
                // pl. "HUF") nagybetűs ISO kódot vár, lásd BillingoInvoiceProvider
                // Currency enumja / LocalizedPriceService ugyanezt a strtoupper()-t.
                currency: strtoupper((string) ($session['currency'] ?? config('invoicing.currency'))),
                // Webhook kontextusban nincs "aktuális" bejelentkezett user/locale
                // (ez egy szerver-szerver Stripe callback, nincs web-kérés nyelve) - a customer SAJÁT tárolt nyelvét explicit locale
                // paraméterként adjuk át a __()-nek, nem az app aktuális locale-ját.
                description: $session['subscription']
                    ? __('payment.invoice_item_subscription', [], $user->preferredLocale())
                    : __('payment.type_labels.one_time', [], $user->preferredLocale()),
                stripePaymentIntentId: $paymentIntentId,
                stripeSubscriptionId: $session['subscription'] ?? null,
                vatRate: $this->stripeTaxRateForCheckoutSession($session),
                paidAt: $paidAt,
                requestCountry: $record?->request_country,
            );
        }

        return $this->successMethod();
    }

    /**
     * Előfizetés-számla sikeres kifizetése: a megújítás (subscription_cycle) és
     * a csomagváltás azonnal számlázott, időarányos különbözete
     * (subscription_update) - lásd INVOICE_PAYMENT_TYPES. Mindkettő fizetési
     * rekordot és számlát kap. Korábban csak a megújítás: a csomagváltáskor
     * levont különbözetről nem készült számla, és a napi egyeztetés sem vette
     * észre (a rekordon nem volt PaymentIntent).
     *
     * A rekord azonosítója a Stripe-számlából képzett (lásd PaymentRecordService::
     * recordStripeInvoicePayment()): a csomagváltásnál a PaymentController már
     * létrehozhatta ugyanezt a rekordot a user azonnali teljesítésre vonatkozó
     * kérésével - a webhook abba írja a kifizetett összeget, nem új sort.
     *
     * A Cashier saját (SQL) állapotkezelését változatlanul hagyjuk (parent hívás).
     */
    protected function handleInvoicePaymentSucceeded(array $payload): Response
    {
        $response = parent::handleInvoicePaymentSucceeded($payload);

        $invoice = $payload['data']['object'] ?? [];
        $type = self::INVOICE_PAYMENT_TYPES[$invoice['billing_reason'] ?? ''] ?? null;

        if ($type === null) {
            $this->recordUninvoicedStripeInvoicePayment($invoice);

            return $response;
        }

        $user = $this->getBillableIncludingDeleted($invoice['customer'] ?? null);

        if (! $user) {
            return $response;
        }

        $stripeInvoiceId = $invoice['id'] ?? null;
        $amountPaid = (int) ($invoice['amount_paid'] ?? 0);
        $subscriptionId = $invoice['parent']['subscription_details']['subscription'] ?? null;

        // Az Invoice objektumon (API 2025-03-31.basil óta) nincs payment_intent -
        // lásd paymentIntentIdForInvoice(). A régi alakú (pl. az admin
        // szimulátor által küldött) payloadé elsőbbséget kap. Minden nem
        // idempotens lépés ELŐTT, lásd recordPaidCheckout().
        $paymentIntentId = $invoice['payment_intent']
            ?? ($amountPaid > 0 ? $this->paymentIntentIdForInvoice($stripeInvoiceId) : null);

        $attributes = [
            'stripe_subscription_id' => $subscriptionId,
            'stripe_customer_id' => $invoice['customer'] ?? null,
            'stripe_payment_intent_id' => $paymentIntentId,
            'amount' => $invoice['amount_paid'] ?? null,
            'currency' => $invoice['currency'] ?? null,
        ];

        try {
            $record = is_string($stripeInvoiceId) && isset($invoice['created'])
                ? $this->paymentRecordService->recordStripeInvoicePayment(
                    (int) $user->getKey(),
                    $stripeInvoiceId,
                    Carbon::createFromTimestamp((int) $invoice['created']),
                    $type,
                    PaymentRecordService::STATUS_SUCCEEDED,
                    $attributes,
                )
                : $this->paymentRecordService->log((int) $user->getKey(), $type, PaymentRecordService::STATUS_SUCCEEDED, $attributes + ['stripe_invoice_id' => $stripeInvoiceId]);
        } catch (Throwable $e) {
            Log::error('Nem sikerült naplózni az előfizetés-számla kifizetését.', [
                'exception' => $e,
                'user_id' => $user->getKey(),
                'stripe_invoice_id' => $stripeInvoiceId,
            ]);

            throw $e;
        }

        // A csomagváltás rekordjába a PaymentController írja a user azonnali
        // teljesítésre vonatkozó kérését. Ha a fizetés csak később teljesült
        // (pl. 3D Secure megerősítés után, lásd PaymentController::
        // redirectToPlanChangePayment()), a visszaigazoló levél innen megy ki -
        // rekordonként legfeljebb egyszer.
        if ($type === PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE && ! $user->trashed()) {
            app(WithdrawalRefundService::class)->sendImmediatePerformanceConfirmation($user, $record);
        }

        $this->queueInvoiceForPayment(
            user: $user,
            idempotencyKey: 'stripe_invoice:'.($stripeInvoiceId ?? ''),
            amount: $amountPaid,
            // Lásd a checkout.session.completed ágon lévő azonos hívás
            // strtoupper()-es kommentjét.
            currency: strtoupper((string) ($invoice['currency'] ?? config('invoicing.currency'))),
            description: __('payment.type_labels.'.$type, [], $user->preferredLocale()),
            stripePaymentIntentId: $paymentIntentId,
            stripeSubscriptionId: $subscriptionId,
            vatRate: $this->stripeTaxRateForInvoice($invoice),
            // A Stripe-számla kifizetésének ideje (status_transitions.paid_at),
            // hiányában az esemény létrejötte - a számla teljesítési dátuma.
            paidAt: isset($invoice['status_transitions']['paid_at'])
                ? Carbon::createFromTimestamp((int) $invoice['status_transitions']['paid_at'])
                : $this->eventTime($payload),
            // Csomagváltásnál a PaymentController által a rekordba írt ország
            // (ha a webhook előbb ért ide, nincs ilyen) - megújításnál nincs,
            // ott a job az előfizetés korábbi számlájáét veszi át.
            requestCountry: $record->request_country,
        );

        return $response;
    }

    /**
     * Kifizetett Stripe-számla, amire a saját folyamataink nem állítanak ki
     * számlát: nem megújítás, nem csomagváltás, és nem is a checkout által
     * számlázott első előfizetés-számla (subscription_create). Jellemzően a
     * Stripe Dashboardon kézzel kiállított és beszedett számla (manual) vagy
     * egy küszöbértékes terhelés (subscription_threshold). Korábban ezekről
     * semmi nem maradt nálunk, így a napi egyeztetés sem láthatta, hogy
     * beszedett pénzhez nincs Billingo-számla.
     *
     * Számlát itt sem állítunk ki (a tétel tartalmát nem ismerjük), de
     * fizetési rekord készül - így az egyeztetés "számla nélküli fizetésként"
     * (orphaned_payments) jelzi -, és azonnali hibajelzés is megy. A rekord
     * azonosítója a Stripe-számlából képzett, tehát az újrakézbesítés nem
     * duplikál.
     *
     * @param  array<string, mixed>  $invoice
     *
     * @throws ApiErrorException
     */
    private function recordUninvoicedStripeInvoicePayment(array $invoice): void
    {
        $billingReason = $invoice['billing_reason'] ?? null;
        $amountPaid = (int) ($invoice['amount_paid'] ?? 0);
        $stripeInvoiceId = $invoice['id'] ?? null;

        if ($billingReason === 'subscription_create' || $amountPaid <= 0 || ! is_string($stripeInvoiceId) || ! isset($invoice['created'])) {
            return;
        }

        $user = $this->getBillableIncludingDeleted($invoice['customer'] ?? null);

        if ($user) {
            // Minden nem idempotens lépés előtt, lásd recordPaidCheckout().
            $paymentIntentId = $invoice['payment_intent'] ?? $this->paymentIntentIdForInvoice($stripeInvoiceId);

            try {
                $this->paymentRecordService->recordStripeInvoicePayment(
                    (int) $user->getKey(),
                    $stripeInvoiceId,
                    Carbon::createFromTimestamp((int) $invoice['created']),
                    PaymentRecordService::TYPE_ONE_TIME,
                    PaymentRecordService::STATUS_SUCCEEDED,
                    [
                        'stripe_customer_id' => $invoice['customer'] ?? null,
                        'stripe_payment_intent_id' => $paymentIntentId,
                        'amount' => $amountPaid,
                        'currency' => $invoice['currency'] ?? null,
                        'stripe_billing_reason' => $billingReason,
                    ],
                );
            } catch (Throwable $e) {
                Log::error('Nem sikerült naplózni a saját folyamaton kívüli Stripe-számla kifizetését.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                    'stripe_invoice_id' => $stripeInvoiceId,
                ]);

                throw $e;
            }
        }

        report(new RuntimeException(sprintf(
            'Saját folyamaton kívüli Stripe-számla kifizetve (%s, billing_reason: %s, %d %s, user: %s) - Billingo-számla nem készült róla, kézzel kell kiállítani.',
            $stripeInvoiceId,
            is_string($billingReason) ? $billingReason : 'nincs',
            $amountPaid,
            strtoupper((string) ($invoice['currency'] ?? '')),
            $user ? '#'.$user->getKey() : 'ismeretlen',
        )));
    }

    /**
     * A Checkout Session lejárt anélkül, hogy a user bármit tett volna (Stripe
     * alapértelmezetten 24 óra után jár le egy be nem fejezett session-t).
     * A checkout.session.completed-hez hasonlóan a session metadata-jában
     * elküldött payment_record_id/user_id alapján, plusz lekérdezés nélkül
     * találjuk meg a hozzá tartozó "pending" rekordot, és zárjuk le
     * "canceled"-re (lásd PaymentController::cancel() a user által
     * kezdeményezett megszakítás párjáért).
     */
    protected function handleCheckoutSessionExpired(array $payload): Response
    {
        $session = $payload['data']['object'] ?? [];

        $userId = $session['metadata']['user_id'] ?? null;
        $paymentRecordId = $session['metadata']['payment_record_id'] ?? null;

        $this->forgetOpenCheckoutSession($session);

        if ($userId && $paymentRecordId) {
            try {
                $this->paymentRecordService->markCanceledIfPending((int) $userId, $paymentRecordId);
            } catch (Throwable $e) {
                Log::error('Nem sikerült a lejárt checkout session pending fizetési rekordját lezárni.', [
                    'exception' => $e,
                    'user_id' => $userId,
                    'payment_record_id' => $paymentRecordId,
                ]);

                throw $e;
            }
        }

        return $this->successMethod();
    }

    /**
     * Sikertelen számlafizetés (pl. előfizetés-megújítás bankkártya-elutasítás miatt).
     *
     * A csomagváltás különbözetének sikertelen levonása (subscription_update)
     * más eset: a váltás ilyenkor nem lép érvénybe (pending update, lásd
     * PaymentController::checkoutPlanWhileLocked()), a user épp a megerősítő
     * oldalon van, ezért felszólító levél sem megy. A rekord ugyanaz, amit a
     * PaymentController "pending" állapotban létrehozott - a státuszát ez nem
     * írja át, mert a fizetés a megerősítő oldalon még teljesülhet.
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $invoice = $payload['data']['object'] ?? [];
        $user = $this->getUserByStripeId($invoice['customer'] ?? null);

        if ($user) {
            $isPlanChange = ($invoice['billing_reason'] ?? null) === 'subscription_update';
            $attributes = [
                'stripe_subscription_id' => $invoice['parent']['subscription_details']['subscription'] ?? null,
                'stripe_customer_id' => $invoice['customer'] ?? null,
                'amount' => $invoice['amount_due'] ?? null,
                'currency' => $invoice['currency'] ?? null,
            ];

            try {
                if ($isPlanChange && is_string($invoice['id'] ?? null) && isset($invoice['created'])) {
                    $this->paymentRecordService->recordStripeInvoicePayment(
                        (int) $user->getKey(),
                        $invoice['id'],
                        Carbon::createFromTimestamp((int) $invoice['created']),
                        PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
                        PaymentRecordService::STATUS_FAILED,
                        $attributes,
                        overwriteStatus: false,
                    );
                } else {
                    $this->paymentRecordService->log(
                        (int) $user->getKey(),
                        $isPlanChange ? PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE : PaymentRecordService::TYPE_SUBSCRIPTION_RENEWAL,
                        PaymentRecordService::STATUS_FAILED,
                        $attributes + ['stripe_invoice_id' => $invoice['id'] ?? null],
                    );
                }
            } catch (Throwable $e) {
                Log::error('Nem sikerült naplózni a sikertelen számlafizetést.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                ]);

                throw $e;
            }

            if ($isPlanChange) {
                return $this->successMethod();
            }

            try {
                $user->notify(new PaymentFailedNotification(
                    (int) ($invoice['amount_due'] ?? 0),
                    (string) ($invoice['currency'] ?? config('invoicing.currency')),
                ));
            } catch (Throwable $e) {
                Log::error('Nem sikerült elküldeni a sikertelen fizetésről szóló emailt.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                ]);
            }
        }

        return $this->successMethod();
    }

    /**
     * Előfizetés lemondva/megszűnt. A Cashier saját (SQL) állapotkezelését
     * változatlanul hagyjuk (parent hívás), csak kiegészítjük egy DynamoDB naplóval.
     */
    protected function handleCustomerSubscriptionDeleted(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionDeleted($payload);

        $subscription = $payload['data']['object'] ?? [];
        $user = $this->getUserByStripeId($subscription['customer'] ?? null);

        if ($user) {
            try {
                $this->paymentRecordService->log(
                    (int) $user->getKey(),
                    PaymentRecordService::TYPE_SUBSCRIPTION,
                    PaymentRecordService::STATUS_CANCELED,
                    [
                        'stripe_subscription_id' => $subscription['id'] ?? null,
                        'stripe_customer_id' => $subscription['customer'] ?? null,
                    ]
                );
            } catch (Throwable $e) {
                Log::error('Nem sikerült naplózni az előfizetés lemondását.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                ]);

                throw $e;
            }

            // Lásd handleCustomerSubscriptionUpdated() docblockja - a
            // megszűnés a usert visszaviszi Free-re, ez is friss QR-keretet
            // igényel a cache lejárta előtt.
            $this->qrService->forgetCachedPlan($user);
        }

        return $response;
    }

    /**
     * Visszatérítés (a kereskedő oldalán elindult, akár a saját
     * VoluntaryRefundService-ünkből, akár kézzel a Stripe
     * Dashboardból) - lásd PaymentRecordService::logRefundIfNotAlreadyLogged()
     * a duplikálás elleni védelemről.
     */
    protected function handleChargeRefunded(array $payload): Response
    {
        $charge = $payload['data']['object'] ?? [];
        $paymentIntentId = $charge['payment_intent'] ?? null;
        $user = $this->getBillableIncludingDeleted($charge['customer'] ?? null);

        if ($user && $paymentIntentId) {
            try {
                $this->paymentRecordService->logRefundIfNotAlreadyLogged(
                    (int) $user->getKey(),
                    $paymentIntentId,
                    (int) ($charge['amount_refunded'] ?? 0),
                    (string) ($charge['currency'] ?? config('invoicing.currency')),
                );
            } catch (Throwable $e) {
                Log::error('Nem sikerült naplózni a visszatérítést a charge.refunded webhook alapján.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                    'payment_intent_id' => $paymentIntentId,
                ]);

                throw $e;
            }
        }

        // Az appon kívül (Stripe Dashboard) indított visszatérítés helyesbítő
        // számlája - késleltetve, hogy az appból indítottak Refund-sora addigra
        // biztosan létrejöjjön (lásd DocumentExternalRefundsJob).
        if ($paymentIntentId && isset($charge['id'])) {
            DocumentExternalRefundsJob::dispatch((string) $charge['id'], (string) $paymentIntentId, $user?->id)
                ->delay(now()->addMinutes(DocumentExternalRefundsJob::DELAY_MINUTES));
        }

        return $this->successMethod();
    }

    /**
     * Utólag meghiúsult visszatérítés (`refund.failed`): a Stripe-nál a
     * visszatérítés még "succeeded"/"pending" volt (ekkor készült a
     * helyesbítő számla és a Refund-sor), később viszont a bank
     * visszautasította, és a pénz nem ment vissza a vevőnek. A helyesbítőt
     * nem vonhatjuk vissza automatikusan (valós számviteli dokumentum), ezért
     * a Refund-sort "failed"-re állítjuk - az Egyeztetés oldal és a napi
     * riasztás ettől jelzi, amíg az admin át nem nézte - és azonnal riasztunk.
     * Idempotens: egy már "failed" sort nem jelez újra. Az appon kívül
     * indított, még nem rögzített visszatérítés meghiúsulásához nincs
     * teendő: a DocumentExternalRefundsJob csak a sikeres visszatérítéseket rögzíti.
     */
    protected function handleRefundFailed(array $payload): Response
    {
        $stripeRefund = $payload['data']['object'] ?? [];
        $stripeRefundId = $stripeRefund['id'] ?? null;

        if (! is_string($stripeRefundId) || $stripeRefundId === '') {
            return $this->successMethod();
        }

        $refund = Refund::where('provider_refund_id', $stripeRefundId)->first();

        if ($refund === null || $refund->status === 'failed' || $refund->status === 'failed_reviewed') {
            return $this->successMethod();
        }

        $refund->update([
            'status' => 'failed',
            'metadata' => [
                ...($refund->metadata ?? []),
                'failure_reason' => $stripeRefund['failure_reason'] ?? null,
                'failed_at' => $this->eventTime($payload)->toIso8601String(),
            ],
        ]);

        report(new RuntimeException(sprintf(
            'Meghiúsult visszatérítés (%s): a(z) #%d user %d %s összege nem ment vissza (ok: %s), a helyesbítő számla viszont már kiment - juttasd vissza a pénzt másképp, és egyeztesd a helyesbítést a könyvelővel (Egyeztetés oldal).',
            $stripeRefundId,
            $refund->user_id,
            $refund->amount,
            $refund->currency,
            $stripeRefund['failure_reason'] ?? 'ismeretlen',
        )));

        return $this->successMethod();
    }

    /**
     * Sikeres kártyás terhelés: a charge payload már tartalmazza a kártya
     * ujjlenyomatát (payment_method_details.card.fingerprint - ugyanaz a
     * kártyaszám mindig ugyanazt adja, így extra Stripe-hívás nem kell). A
     * hash-ét a user jelei közé mentjük (lásd AbuseSignalService): tiltott
     * fiók kártyájával fizető új fiók korlátozott állapotba kerül admin
     * ellenőrzésre, a vásárlással rendelkező törölt fiók kártyájával fizető
     * pedig nem kér újabb önkiszolgáló visszatérítést. Hibánál a webhook
     * attól még sikeres (ez csak kiegészítő védelem).
     */
    protected function handleChargeSucceeded(array $payload): Response
    {
        $charge = $payload['data']['object'] ?? [];
        $fingerprint = $charge['payment_method_details']['card']['fingerprint'] ?? null;
        $user = $this->getUserByStripeId($charge['customer'] ?? null);

        if ($user && is_string($fingerprint) && $fingerprint !== '') {
            try {
                $this->abuseSignalService->recordAndEnforce($user, AbuseSignalKind::Card, $fingerprint);
            } catch (Throwable $e) {
                Log::error('Nem sikerült menteni a kártya-ujjlenyomatot a charge.succeeded webhook alapján.', [
                    'exception' => $e,
                    'user_id' => $user->getKey(),
                ]);
            }
        }

        return $this->successMethod();
    }

    /**
     * Bankkártya-vitatás (chargeback) megnyitása.
     */
    protected function handleChargeDisputeCreated(array $payload): Response
    {
        $this->handleChargeDispute($payload, closed: false);

        return $this->successMethod();
    }

    /**
     * Bankkártya-vitatás lezárása (nyert/vesztett/stb.).
     */
    protected function handleChargeDisputeClosed(array $payload): Response
    {
        $this->handleChargeDispute($payload, closed: true);

        return $this->successMethod();
    }

    /**
     * A Stripe Dispute objektum nem tartalmaz közvetlen `customer` mezőt
     * (csak `charge`/`payment_intent`), ezért itt egy plusz Stripe API
     * hívással (charges->retrieve()) oldjuk meg a user beazonosítását -
     * ugyanezt a mintát követi maga a Cashier is a
     * handleInvoicePaymentActionRequired()-jában (paymentIntents->retrieve()).
     */
    private function handleChargeDispute(array $payload, bool $closed): void
    {
        $dispute = $payload['data']['object'] ?? [];
        $chargeId = $dispute['charge'] ?? null;
        $disputeId = $dispute['id'] ?? null;

        if (! $chargeId || ! $disputeId) {
            return;
        }

        try {
            $charge = Cashier::stripe()->charges->retrieve($chargeId);
            $user = $this->getBillableIncludingDeleted($charge->customer ?? null);

            if (! $user) {
                return;
            }

            $paymentIntentId = $dispute['payment_intent'] ?? null;
            $amount = (int) ($dispute['amount'] ?? 0);
            $currency = (string) ($dispute['currency'] ?? config('invoicing.currency'));

            if ($closed) {
                $this->paymentRecordService->logDisputeClosed(
                    (int) $user->getKey(),
                    $paymentIntentId,
                    $amount,
                    $currency,
                    $disputeId,
                    (string) ($dispute['status'] ?? 'unknown'),
                );

                // Elvesztett vita: a bank visszaadta a pénzt, de az előfizetés
                // magától tovább fut, és a számla sem helyesbítődik - mindkettő
                // döntést kér (lemondás, könyvelés), ezért az adminnak jelezzük.
                if (($dispute['status'] ?? null) === 'lost') {
                    $this->reportLostDispute($user, $disputeId, $amount, $currency);
                }
            } else {
                $this->paymentRecordService->logDisputeOpened(
                    (int) $user->getKey(),
                    $paymentIntentId,
                    $amount,
                    $currency,
                    $disputeId,
                );
            }
        } catch (Throwable $e) {
            Log::error('Nem sikerült feldolgozni a bankkártya-vitatás eseményt.', [
                'exception' => $e,
                'dispute_id' => $disputeId,
                'closed' => $closed,
            ]);

            throw $e;
        }
    }

    /**
     * Ugyanazon a webhookon belül a Cashier szülő-handlere és a mi
     * kiegészítésünk (pl. handleCustomerSubscriptionDeleted()) is ugyanazt a
     * Stripe customert keresi - a users lekérdezés csak egyszer fut le. A
     * memo a handleWebhook() elején ürül, mert a Laravel a controller-
     * példányt a route-on tartja (több webhook egy processben, pl. tesztben).
     *
     * @var array<string, User|null>
     */
    private array $usersByStripeId = [];

    /**
     * Egy esemény feldolgozásának zárja ennyi idő után magától lejár - egy
     * menet közben leállt folyamat zárja így nem akadályozza a Stripe
     * újraküldését (az első újraküldés jellemzően perceken belül jön, a
     * későbbiek órás nagyságrendben). Bőven hosszabb egy webhook valós
     * feldolgozási idejénél.
     */
    private const int PROCESSING_LOCK_SECONDS = 300;

    /**
     * A Stripe egy eseményt többször is kézbesíthet (újraküldés timeout vagy
     * hálózati hiba után, ritkán ok nélkül is), a handlerek viszont nem mind
     * idempotensek: a megújítás, a sikertelen fizetés, a lemondás és a
     * vita minden kézbesítéskor új fizetési napló-sort írt (dupla sor a
     * fizetési előzményekben és a bevételi statisztikában), a sikertelen
     * fizetés pedig újra kiküldte a felszólító levelet. A számla ettől
     * függetlenül is idempotens (idempotency_key).
     *
     * Ezért az esemény id-ját (evt_...) az aláírás-ellenőrzés UTÁN (a
     * Cashier konstruktorbeli middleware-je) így kezeljük:
     * - a zár és a jelölés a MEGOSZTOTT MySQL-ben él (stripe_webhook_events,
     *   lásd App\Models\StripeWebhookEvent), nem a régió Redisében: több
     *   régiónál ugyanaz az esemény két régióba is kézbesülhet;
     * - a feldolgozás idejére egy rövid életű zárat veszünk
     *   (PROCESSING_LOCK_SECONDS): egy párhuzamos kézbesítés 409-et kap, és a
     *   Stripe később újraküldi;
     * - a "feldolgozva" jelölés (StripeWebhookEvent::RETENTION_DAYS) csak a SIKERES
     *   feldolgozás után kerül fel, utána minden kézbesítés feldolgozás
     *   nélkül 200-at kap.
     * Korábban a jelölés a feldolgozás ELŐTT került fel, és csak kivétel
     * esetén töröltük. Ha a PHP-folyamat menet közben leállt (időtúllépés,
     * deploy, memóriahiba), a hibakezelés nem futott le: az esemény 7 napig
     * feldolgozottnak számított, a Stripe újraküldéseit eldobtuk, és pl. egy
     * kifizetett előfizetés sora nem jött létre. Most egy ilyen leállás után
     * a zár legkésőbb PROCESSING_LOCK_SECONDS múlva lejár, és a Stripe
     * következő újraküldése feldolgozza.
     *
     * Ezért a handlerek a saját (fizetési napló) írásuk hibáját naplózás után
     * TOVÁBBDOBJÁK: korábban elnyelték, a webhook 200-at adott, az esemény
     * feldolgozottnak számított, és pl. egy átmeneti DynamoDB-hiba után a
     * kifizetett checkout rekordja örökre "pending" maradt. Továbbdobni csak
     * ott szabad, ahol az újrafeldolgozás biztonságos: a kivétel minden
     * nem idempotens lépés ELŐTT keletkezik (a Cashier szülő-handlere és a
     * számla-job idempotens). A kiegészítő lépések (levél, kártya-
     * ujjlenyomat, azonnali teljesítés visszaigazolása) hibája továbbra is
     * csak naplózódik - ezek újrafuttatása duplikálna (pl. a fizetési naplót
     * a felszólító levél előtt már beírtuk).
     */
    public function handleWebhook(Request $request): Response
    {
        $this->usersByStripeId = [];

        // A Cashier az aláírás ellenőrzését (VerifyWebhookSignature) csendben
        // kihagyja, ha nincs STRIPE_WEBHOOK_SECRET - ilyenkor bárki hamis
        // eseményt küldhetne (ingyenes előfizetés, tetszőleges usernek
        // számla). Lokál és teszt környezeten kívül ezért titok nélkül
        // semmit nem dolgozunk fel: az 5xx-es választ a Stripe 3 napig
        // újraküldi, így a titok beállítása után az események feldolgozódnak.
        if (blank(config('cashier.webhook.secret')) && ! app()->environment(self::UNSIGNED_WEBHOOK_ENVIRONMENTS)) {
            report(new RuntimeException('Stripe webhook: nincs STRIPE_WEBHOOK_SECRET beállítva - az esemény feldolgozása megtagadva.'));

            return new Response('Webhook signing secret is not configured', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $eventId = json_decode($request->getContent(), true)['id'] ?? null;

        if (! is_string($eventId) || strlen($eventId) > 255) {
            return parent::handleWebhook($request);
        }

        // A zár és a "feldolgozva" jelölés a megosztott MySQL-ben él (lásd
        // App\Models\StripeWebhookEvent): ugyanaz az esemény két régióba is
        // kézbesülhet, a régió saját Redise ezt nem látná.
        $lockOwner = Str::random(32);
        $claim = StripeWebhookEvent::claim($eventId, self::PROCESSING_LOCK_SECONDS, $lockOwner);

        if ($claim === StripeWebhookEvent::PROCESSED) {
            return $this->successMethod();
        }

        if ($claim === StripeWebhookEvent::BUSY) {
            return new Response('Webhook event is already being processed', Response::HTTP_CONFLICT);
        }

        $succeeded = false;

        try {
            $response = parent::handleWebhook($request);

            if ($response->isSuccessful()) {
                StripeWebhookEvent::markProcessed($eventId);
                $succeeded = true;
            }

            return $response;
        } finally {
            if (! $succeeded) {
                StripeWebhookEvent::release($eventId, $lockOwner);
            }
        }
    }

    /**
     * @param  string|null  $stripeId
     */
    protected function getUserByStripeId($stripeId): ?User
    {
        if ($stripeId === null) {
            return null;
        }

        if (! array_key_exists($stripeId, $this->usersByStripeId)) {
            $this->usersByStripeId[$stripeId] = parent::getUserByStripeId($stripeId);
        }

        return $this->usersByStripeId[$stripeId];
    }

    private function reportLostDispute(User $user, string $disputeId, int $amount, string $currency): void
    {
        $validSubscriptions = $user->subscriptions()->get()
            ->filter(fn (Subscription $subscription): bool => $subscription->valid())
            ->pluck('stripe_id');

        report(new RuntimeException(sprintf(
            'Elvesztett bankkártya-vitatás (%s): a(z) #%d user bankja visszaadta a(z) %d %s összeget. Érvényes előfizetései: %s - döntsd el, lemondod-e, és a számla helyesbítését egyeztesd a könyvelővel.',
            $disputeId,
            $user->id,
            $amount,
            strtoupper($currency),
            $validSubscriptions->isEmpty() ? 'nincs' : $validSubscriptions->implode(', '),
        )));
    }

    /**
     * Mint getUserByStripeId(), de a törölt (soft-deleted, anonimizált) fiókot
     * is megtalálja: a pénzmozgás (kifizetés, visszatérítés, vita) naplója és
     * számlája a fiók törlése után is jár - pl. a törlés előtt kifizetett, de
     * csak utána feldolgozott megújításról. A számlázási adatok a megőrzési
     * kötelezettség miatt a törlés után is megmaradnak (lásd
     * AccountDeletionService). Az előfizetés-szinkron és a userhez szóló
     * levelek továbbra is csak élő fiókra futnak.
     */
    private function getBillableIncludingDeleted(?string $stripeId): ?User
    {
        if ($stripeId === null) {
            return null;
        }

        if (isset($this->usersByStripeId[$stripeId])) {
            return $this->usersByStripeId[$stripeId];
        }

        // Egy lekérdezés az élő és a törölt fiókra (korábban előbb az élőt,
        // majd külön a töröltet kereste). Az élő találat a webhook közös
        // memójába is bekerül (lásd getUserByStripeId()).
        $user = User::withTrashed()->where('stripe_id', $stripeId)->first();

        if ($user === null || ! $user->trashed()) {
            $this->usersByStripeId[$stripeId] = $user;
        }

        return $user;
    }

    /**
     * A lezárult vagy lejárt Checkout Session már nem "nyitott" - a következő
     * checkout újat indíthat (lásd App\Support\OpenCheckoutSession).
     *
     * @param  array<string, mixed>  $session
     */
    private function forgetOpenCheckoutSession(array $session): void
    {
        $userId = $session['metadata']['user_id'] ?? null;
        $subscriptionType = $session['metadata']['subscription_type'] ?? null;

        if ($userId && is_string($subscriptionType) && isset($session['id'])) {
            OpenCheckoutSession::forgetIfMatches((int) $userId, $subscriptionType, (string) $session['id']);
        }
    }

    /**
     * Biztonsági háló a PaymentController::checkoutPlan() zárja és a nyitott
     * session újrahasznosítása mellé: ha egy usernek mégis két érvényes,
     * azonos típusú előfizetése lett (pl. két, a védelem előtt indított
     * Checkout Session-t is kifizetett), az dupla terhelés - jelezzük a
     * hibajelentőn át, hogy az admin lemondja és visszatérítse a fölöslegeset.
     * Nem dobja tovább: a Cashier már elmentette az előfizetést, a webhook
     * újrafuttatása ezen nem segítene.
     */
    private function reportDuplicateSubscriptions(User $user, ?string $subscriptionType): void
    {
        if (! is_string($subscriptionType)) {
            return;
        }

        $validSubscriptions = $user->subscriptions()
            ->where('type', $subscriptionType)
            ->orderBy('id')
            ->get()
            ->filter(fn (Subscription $subscription): bool => $subscription->valid());

        if ($validSubscriptions->count() > 1) {
            report(new RuntimeException(sprintf(
                'Dupla előfizetés: a(z) #%d usernek %d érvényes "%s" típusú előfizetése van (%s) - a fölöslegeset le kell mondani és vissza kell téríteni.',
                $user->id,
                $validSubscriptions->count(),
                $subscriptionType,
                $validSubscriptions->pluck('stripe_id')->implode(', '),
            )));
        }
    }

    /**
     * Egy kifizetett Stripe-számla (in_...) PaymentIntent-je. Előfizetéses
     * fizetésnél sem a Checkout Session (a payment_intent csak payment módban
     * van kitöltve), sem az Invoice objektum (az API 2025-03-31.basil verziója
     * óta) nem hordozza: a kifizetést az InvoicePayment objektumok írják le -
     * ugyanígy olvassa a Cashier Subscription::latestPayment() is. Enélkül az
     * előfizetéses számlákhoz nem tartozott PaymentIntent, így a visszatérítés
     * (WithdrawalRefundService, AdminRefundController), a helyesbítő számla
     * (VoluntaryRefundService) és a napi számla-egyeztetés
     * (InvoiceReconciliationService::orphanedPayments()) sem találta meg őket.
     *
     * Null, ha a számlát nem PaymentIntent fizette (pl. a Dashboardon kézzel
     * fizetettnek jelölték). Stripe-hibánál továbbdob: a webhook 5xx-et ad, a
     * Stripe később újraküldi - a hívók ezért minden nem idempotens lépés
     * előtt hívják.
     *
     * @throws ApiErrorException
     */
    private function paymentIntentIdForInvoice(?string $stripeInvoiceId): ?string
    {
        if ($stripeInvoiceId === null || $stripeInvoiceId === '') {
            return null;
        }

        try {
            $payments = Cashier::stripe()->invoicePayments->all(['invoice' => $stripeInvoiceId, 'status' => 'paid']);
        } catch (ApiErrorException $e) {
            Log::error('Nem sikerült lekérdezni a Stripe-számla kifizetését.', [
                'exception' => $e,
                'stripe_invoice_id' => $stripeInvoiceId,
            ]);

            throw $e;
        }

        foreach ($payments->data as $invoicePayment) {
            $paymentIntent = $invoicePayment->payment->payment_intent ?? null;

            if ($paymentIntent instanceof PaymentIntent) {
                return $paymentIntent->id;
            }

            if (is_string($paymentIntent) && $paymentIntent !== '') {
                return $paymentIntent;
            }
        }

        return null;
    }

    /**
     * A "pending" Invoice létrehozását (és utána a tényleges kiállítás
     * queue-nak való átadását) a CreatePendingInvoiceJob végzi - lásd ott a
     * docblockot arról, miért NEM szinkron ez a lépés (korábban itt volt,
     * try/catch-csel minden hibát csendben, retry nélkül elnyelve). Ez a
     * metódus csak a Stripe payload-ból kiolvasott adatokat adja tovább a
     * jobnak, semmilyen saját (DB-t érintő) logikát nem tartalmaz - a
     * webhook válasza emiatt sosem várja meg, és sosem függ egy esetleges
     * DB-hibától.
     */
    /**
     * A Checkout Session-ön a Stripe Tax által számolt kulcs - csak ha a
     * session-ön be volt kapcsolva (lásd PaymentController::
     * taxCheckoutOptions()), és a számítás le is zárult (lásd
     * stripeTaxCalculationCompleted()): a total_details.amount_tax adó nélkül
     * is 0-val jön, amiből korábban "0%" lett volna. Az adó nélküli összeg a
     * végösszeg mínusz az adó - ez bruttó és nettó árnál, kedvezménnyel is
     * helyes (az amount_subtotal nem: lásd VatRateResolver::fromStripeAmounts()).
     *
     * @param  array<string, mixed>  $session
     */
    private function stripeTaxRateForCheckoutSession(array $session): ?string
    {
        if (! $this->stripeTaxCalculationCompleted($session) || ! isset($session['amount_total'], $session['total_details']['amount_tax'])) {
            return null;
        }

        $tax = (int) $session['total_details']['amount_tax'];

        return $this->vatRateResolver->fromStripeAmounts((int) $session['amount_total'] - $tax, $tax);
    }

    /**
     * A Stripe Invoice-on (megújítás, csomagváltás) a Stripe Tax által
     * számolt kulcs. A 2025-03-31.basil API-verzió óta nincs "tax" mező: az
     * adó a total_taxes tételeinek összege, az adó nélküli összeg a
     * total_excluding_tax. Korábban a megszűnt "tax" mezőt olvastuk, ezért a
     * Stripe-kulcs megújításkor sosem érkezett meg.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function stripeTaxRateForInvoice(array $invoice): ?string
    {
        if (! $this->stripeTaxCalculationCompleted($invoice) || ! isset($invoice['total_excluding_tax'], $invoice['total_taxes'])) {
            return null;
        }

        $tax = (int) array_sum(array_column((array) $invoice['total_taxes'], 'amount'));

        return $this->vatRateResolver->fromStripeAmounts((int) $invoice['total_excluding_tax'], $tax);
    }

    /**
     * A Stripe Tax be volt kapcsolva, és le is zárta a számítást
     * (automatic_tax.status = complete). Hiányos vevőcímnél
     * (requires_location_inputs) vagy hibánál (failed) a Stripe adó nélkül
     * terhel, és a 0 adóból korábban 0%-os számla lett - ilyenkor a vevő
     * országa szerinti config-kulcs a mérvadó (lásd VatRateResolver::resolve()).
     *
     * @param  array<string, mixed>  $stripeObject  Checkout Session vagy Invoice
     */
    private function stripeTaxCalculationCompleted(array $stripeObject): bool
    {
        return ($stripeObject['automatic_tax']['enabled'] ?? false)
            && ($stripeObject['automatic_tax']['status'] ?? null) === 'complete';
    }

    private function queueInvoiceForPayment(
        User $user,
        string $idempotencyKey,
        int $amount,
        string $currency,
        string $description,
        ?string $stripePaymentIntentId,
        ?string $stripeSubscriptionId,
        ?string $vatRate = null,
        ?CarbonInterface $paidAt = null,
        ?string $requestCountry = null,
    ): void {
        if ($amount <= 0) {
            return;
        }

        CreatePendingInvoiceJob::dispatch(
            userId: $user->id,
            idempotencyKey: $idempotencyKey,
            amount: $amount,
            currency: $currency,
            description: $description,
            stripePaymentIntentId: $stripePaymentIntentId,
            stripeSubscriptionId: $stripeSubscriptionId,
            vatRate: $vatRate,
            paidAt: $paidAt,
            requestCountry: $requestCountry,
        );
    }

    /**
     * Az esemény létrejöttének ideje (a payload "created" mezője), hiányában
     * (pl. kézzel összerakott tesztpayload) a mostani idő.
     *
     * @param  array<string, mixed>  $payload
     */
    private function eventTime(array $payload): CarbonInterface
    {
        return isset($payload['created']) ? Carbon::createFromTimestamp((int) $payload['created']) : now();
    }
}
