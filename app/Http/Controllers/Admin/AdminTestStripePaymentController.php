<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\PaymentRecordService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe fizetés/webhook szimulátor - a social login szimulátor (lásd
 * AdminTestSocialLoginController) mintájára. Két, egymástól független részt
 * fed le:
 *
 * 1. "Átirányítás szimulálása" - a PaymentController::success()/cancel()
 *    végpontokra navigál, ugyanúgy, ahogy a Stripe Checkout tenné sikeres/
 *    megszakított fizetés után. Mivel cancel() a JELENLEG bejelentkezett
 *    (auth()->user()->id) userhez tartozó pending rekordot zárja le, ehhez a
 *    admin SAJÁT fiókjához hozunk létre egy teszt "pending" rekordot.
 *
 * 2. "Webhook szimulálása" - egy tetszőleges Stripe esemény JSON payloadját
 *    építi fel (lásd buildEventPayload()), Stripe módjára aláírja, majd a
 *    VALÓDI /stripe/webhook route-ot futtatja le rajta a teljes HTTP
 *    kernelen (middleware-ekkel, aláírás-ellenőrzéssel együtt) - lásd
 *    dispatchWebhookRequest() docblockja arról, miért ez (és nem egy valódi
 *    kimenő hálózati hívás) a helyes módszer.
 *
 * Csak nem-production környezetben érhető el ('non-production' route-middleware),
 * ugyanúgy, mint a social login szimulátor - lásd ott a docblockot a fiók-átvételi kockázatról, ami itt is
 * fennáll (a "customer.subscription.deleted"/"invoice.payment_failed"/stb.
 * események tetszőleges felhasználóra kiváltják a valós mellékhatásokat -
 * pl. email küldését -, ha ismered a stripe_id-jét).
 */
class AdminTestStripePaymentController extends Controller
{
    private const EVENT_TYPES = [
        'checkout.session.completed',
        'checkout.session.expired',
        'invoice.payment_succeeded',
        'invoice.payment_failed',
        'customer.subscription.deleted',
        'charge.succeeded',
        'charge.refunded',
        'charge.dispute.created',
        'charge.dispute.closed',
    ];

    private const SESSION_OWN_PENDING_KEY = 'admin_test_stripe.own_pending_record_id';

    public function index(Request $request, PaymentRecordService $paymentRecordService): View
    {
        $userQuery = $request->query('user_query');
        $foundUser = null;
        $pendingRecords = collect();

        if ($userQuery) {
            $foundUser = User::findByEmailOrId($userQuery);

            if ($foundUser) {
                $pendingRecords = $paymentRecordService->getForUser($foundUser->id)
                    ->filter(fn ($record) => $record->status === PaymentRecordService::STATUS_PENDING)
                    ->values();
            }
        }

        // Ha az admin egy VALÓDI checkout-ot indított el (a sima /payment
        // oldalról, nem ezzel a szimulátorral) és sikeres fizetéssel tért is
        // vissza, a hozzá tartozó rekord itt "pending" marad, amíg a valódi
        // Stripe webhook meg nem érkezik - dev környezetben ez tipikusan
        // sosem történik meg (nincs Stripe CLI/webhook forwarder), ezért itt
        // felkínáljuk ezeket, hogy egy kattintással be lehessen fejezni a
        // hozzájuk tartozó webhook-hívást.
        $ownPendingRecords = $paymentRecordService->getForUser((int) Auth::id())
            ->filter(fn ($record) => $record->status === PaymentRecordService::STATUS_PENDING)
            ->values();

        return view('admin.test.stripe-payment', [
            'eventTypes' => self::EVENT_TYPES,
            'userQuery' => $userQuery,
            'foundUser' => $foundUser,
            'pendingRecords' => $pendingRecords,
            'ownPendingRecords' => $ownPendingRecords,
            'ownPendingRecordId' => session(self::SESSION_OWN_PENDING_KEY),
            'defaultCurrency' => strtolower((string) config('cashier.currency', 'huf')),
        ]);
    }

    /**
     * "Pending" teszt-rekordot hoz létre a JELENLEG bejelentkezett adminhoz,
     * hogy utána a valódi payment.cancel route-tal ki lehessen próbálni a
     * megszakítás utáni átirányítást (lásd osztály-docblock 1. pont).
     */
    public function createOwnPendingRecord(PaymentRecordService $paymentRecordService): RedirectResponse
    {
        $record = $paymentRecordService->createPending((int) Auth::id(), PaymentRecordService::TYPE_ONE_TIME);

        session([self::SESSION_OWN_PENDING_KEY => $record->id]);

        return redirect()->route('admin.test.stripe-payment.index')
            ->with('success', __('admin.test_stripe_payment.own_pending_created', ['id' => $record->id]));
    }

    /**
     * "Pending" teszt-rekordot hoz létre egy kiválasztott (nem admin) userhez,
     * hogy legyen mit átadni a checkout.session.completed/expired webhook
     * payload_record_id mezőjének (lásd osztály-docblock 2. pont).
     */
    public function createUserPendingRecord(Request $request, PaymentRecordService $paymentRecordService): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in([PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::TYPE_SUBSCRIPTION])],
        ]);

        $record = $paymentRecordService->createPending((int) $data['user_id'], $data['type']);

        return redirect()->route('admin.test.stripe-payment.index', ['user_query' => $data['user_id']])
            ->with('success', __('admin.test_stripe_payment.user_pending_created', ['id' => $record->id]));
    }

    public function sendWebhook(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'event_type' => ['required', 'string', Rule::in(self::EVENT_TYPES)],
            'user_id' => ['nullable', 'integer'],
            'payment_record_id' => ['nullable', 'string', 'max:255'],
            'stripe_customer_id' => ['nullable', 'string', 'max:255'],
            'stripe_subscription_id' => ['nullable', 'string', 'max:255'],
            'stripe_payment_intent_id' => ['nullable', 'string', 'max:255'],
            'stripe_charge_id' => ['nullable', 'string', 'max:255'],
            'stripe_dispute_id' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'billing_reason' => ['nullable', 'string', 'in:subscription_cycle,manual'],
            'dispute_outcome' => ['nullable', 'string', 'in:won,lost'],
            'card_fingerprint' => ['nullable', 'string', 'max:64'],
        ]);

        $payload = $this->buildEventPayload($data);
        $response = $this->dispatchWebhookRequest($payload);

        return redirect()->route('admin.test.stripe-payment.index', array_filter(['user_query' => $data['user_id'] ?? null]))
            ->with($response->getStatusCode() < 300 ? 'success' : 'error', __('admin.test_stripe_payment.webhook_result', [
                'status' => $response->getStatusCode(),
                'body' => Str::limit((string) $response->getContent(), 300),
            ]));
    }

    /**
     * A payload eseménytípusonként eltérő "data.object" alakja - lásd
     * StripeWebhookController megfelelő handle*() metódusait arról, pontosan
     * mely mezőket olvassák ki (ugyanazokat a kulcsokat használjuk itt).
     */
    private function buildEventPayload(array $data): array
    {
        $amount = (int) ($data['amount'] ?? 2000);
        $currency = strtolower((string) ($data['currency'] ?? config('cashier.currency', 'huf')));
        $paymentIntentId = ($data['stripe_payment_intent_id'] ?? null) ?: 'pi_test_'.Str::random(16);
        $subscriptionId = ($data['stripe_subscription_id'] ?? null) ?: null;
        $customerId = ($data['stripe_customer_id'] ?? null) ?: null;
        $chargeId = ($data['stripe_charge_id'] ?? null) ?: null;
        $disputeId = ($data['stripe_dispute_id'] ?? null) ?: null;

        $object = match ($data['event_type']) {
            'checkout.session.completed', 'checkout.session.expired' => [
                'id' => 'cs_test_'.Str::random(16),
                'object' => 'checkout.session',
                'payment_intent' => $paymentIntentId,
                'subscription' => $subscriptionId,
                'customer' => $customerId,
                'amount_total' => $amount,
                'currency' => $currency,
                'metadata' => [
                    'user_id' => (string) ($data['user_id'] ?? ''),
                    'payment_record_id' => (string) ($data['payment_record_id'] ?? ''),
                ],
            ],
            'invoice.payment_succeeded', 'invoice.payment_failed' => [
                'id' => 'in_test_'.Str::random(16),
                'object' => 'invoice',
                'customer' => $customerId,
                'billing_reason' => $data['billing_reason'] ?? 'subscription_cycle',
                'amount_paid' => $amount,
                'amount_due' => $amount,
                'currency' => $currency,
                'payment_intent' => $paymentIntentId,
                'parent' => [
                    'subscription_details' => ['subscription' => $subscriptionId],
                ],
            ],
            'customer.subscription.deleted' => [
                'id' => $subscriptionId ?: 'sub_test_'.Str::random(14),
                'object' => 'subscription',
                'customer' => $customerId,
                'status' => 'canceled',
                'items' => ['object' => 'list', 'data' => []],
            ],
            'charge.succeeded' => [
                'id' => $chargeId ?: 'ch_test_'.Str::random(16),
                'object' => 'charge',
                'customer' => $customerId,
                'payment_intent' => $paymentIntentId,
                'amount' => $amount,
                'currency' => $currency,
                'payment_method_details' => [
                    'type' => 'card',
                    'card' => ['fingerprint' => ($data['card_fingerprint'] ?? null) ?: 'fp_test_'.Str::random(12)],
                ],
            ],
            'charge.refunded' => [
                'id' => $chargeId ?: 'ch_test_'.Str::random(16),
                'object' => 'charge',
                'customer' => $customerId,
                'payment_intent' => $paymentIntentId,
                'amount_refunded' => $amount,
                'currency' => $currency,
            ],
            'charge.dispute.created', 'charge.dispute.closed' => [
                'id' => $disputeId ?: 'dp_test_'.Str::random(14),
                'object' => 'dispute',
                'charge' => $chargeId,
                'payment_intent' => $paymentIntentId,
                'amount' => $amount,
                'currency' => $currency,
                'status' => $data['event_type'] === 'charge.dispute.closed'
                    ? ($data['dispute_outcome'] ?? 'won')
                    : 'warning_needs_response',
            ],
            default => [],
        };

        return [
            'id' => 'evt_test_'.Str::random(24),
            'object' => 'event',
            'type' => $data['event_type'],
            'created' => time(),
            'livemode' => false,
            'data' => ['object' => $object],
        ];
    }

    /**
     * A payloadot a Stripe valódi aláírási sémája szerint írjuk alá (lásd
     * tests/Feature/StripeWebhookControllerTest.php postWebhook() helperje,
     * ugyanez a HMAC-számítás), majd a VALÓDI /stripe/webhook route-ot
     * futtatjuk le a teljes HTTP kernelen (routing + middleware, TEHÁT a
     * Cashier VerifyWebhookSignature-je is ténylegesen lefut) - nem egy
     * kimenő hálózati HTTP hívással (ami docker-hálózati topológiafüggő
     * lenne, lásd monitoring-nginx-container elérhetőségét a php konténerből),
     * hanem in-process Kernel::handle()-lel, pontosan úgy, ahogy Laravel
     * saját tesztkliense ($this->post()) is teszi. A szimulált kérés
     * szándékosan cookie/session nélküli (akárcsak egy valódi Stripe
     * szerver-szerver hívás), így az admin saját munkamenetét nem érinti.
     */
    private function dispatchWebhookRequest(array $payload): Response
    {
        $body = json_encode($payload);
        $timestamp = time();
        $secret = (string) config('cashier.webhook.secret');
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        // Abszolút URL-lel (nem relatív '/stripe/webhook'-kal) hívjuk a
        // Request::create()-ot, mert relatív URI esetén Symfony a
        // "http://localhost" default hostot venné fel - az valódi
        // route()/url() hívásokhoz még csak-csak jó lenne, de a Kernel::
        // handle() a VÉGÉN NEM állítja vissza az eredeti (ebben a metódusban
        // futó admin) requestet a konténerben, tehát enélkül a saját
        // controller-válaszunk (redirect()->route(...)) is a rossz hostra
        // (localhost) mutatna utána - lásd az explicit visszaállítást lent.
        $webhookRequest = Request::create(
            url('/stripe/webhook'),
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $body,
        );

        $originalRequest = request();
        $kernel = app(Kernel::class);

        try {
            $response = $kernel->handle($webhookRequest);
            $kernel->terminate($webhookRequest, $response);

            return $response;
        } finally {
            app()->instance('request', $originalRequest);
        }
    }
}
