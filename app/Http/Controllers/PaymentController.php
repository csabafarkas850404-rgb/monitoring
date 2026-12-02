<?php

namespace App\Http\Controllers;

use App\Contracts\PurchasablePlan;
use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;
use App\Http\Requests\CheckoutEventInviteSubscriptionRequest;
use App\Http\Requests\CheckoutPlanRequest;
use App\Http\Requests\CheckoutSubscriptionRequest;
use App\Models\DynamoPaymentRecord;
use App\Models\User;
use App\Services\EventInviteQuotaService;
use App\Services\LegalComplianceService;
use App\Services\LocalizedPriceService;
use App\Services\PaymentRecordService;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use App\Services\WithdrawalRefundService;
use App\Support\OpenCheckoutSession;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Exceptions\SubscriptionUpdateFailure;
use Laravel\Cashier\Payment;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Stripe\Subscription as StripeSubscription;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    /**
     * Lásd checkoutPlan(): ennyi ideig tartjuk legfeljebb a checkout-zárat
     * (a Stripe-hívások ennél jóval rövidebbek), és ennyit vár rá egy
     * egyidejű második kérés.
     */
    private const int CHECKOUT_LOCK_SECONDS = 60;

    private const int CHECKOUT_LOCK_WAIT_SECONDS = 15;

    /**
     * A csomagok ára elsősorban a user számlázási címének országa alapján
     * lokalizálva jelenik meg, kitöltött cím hiányában a látogató
     * földrajzi helyzetére (X-Country-Code fejléc) esve vissza - lásd
     * LocalizedPriceService::currencyForUser() docblockja. Ha egy csomaghoz nincs
     * konfigurált Stripe price ID, vagy a lokalizált ár lekérdezése elhasal
     * (pl. STRIPE_SECRET nincs beállítva lokálban), egyszerűen NEM jelenik
     * meg ár - SZÁNDÉKOSAN nincs kódba égetett fallback-összeg, hogy a
     * megjelenített ár mindig, kizárólag a Stripe-on ténylegesen beállított
     * értékkel egyezzen (egy elavult/béta-teszthez felvitt hardcode-olt szám
     * könnyen elcsúszna a valós Stripe ártól).
     *
     * Két, EGYMÁSTÓL FÜGGETLEN csomag-létra jelenik meg: a match-keret
     * (SubscriptionPlan) és az esemény-meghívás keret (EventInvitePlan,
     * lásd EventInviteQuotaService) - lásd App\Contracts\PurchasablePlan.
     * MINDKÉT létránál a Free szint is megjelenik (első helyen, lásd
     * ::cases() deklarációs sorrendje), nem csak a fizetős szintek.
     */
    public function choose(LocalizedPriceService $priceService, EventInviteQuotaService $eventInviteQuotaService): Response
    {
        $user = auth()->user();
        $currency = $priceService->currencyForUser($user);

        $eventInvitesEnabled = (bool) config('services.stripe.event_invites_enabled');

        // Mindkét létra árai egyetlen cache-olvasással (lásd
        // LocalizedPriceService::localizedPrices()). Kikapcsolt esemény-meghívó
        // csomagoknál (lásd config/services.php) azok árait sem kérjük le.
        $stripePriceIds = collect([...SubscriptionPlan::cases(), ...($eventInvitesEnabled ? EventInvitePlan::cases() : [])])
            ->map(fn (PurchasablePlan $plan) => $plan->stripePriceId())
            ->filter()
            ->unique()
            ->values()
            ->all();
        $localizedPrices = $priceService->localizedPrices($stripePriceIds, $currency);

        return response()->view('payment.choose', [
            'planPrices' => $this->localizedPlanPrices(SubscriptionPlan::cases(), $localizedPrices, $priceService),
            'eventInvitesEnabled' => $eventInvitesEnabled,
            'eventInvitePlanPrices' => $eventInvitesEnabled ? $this->localizedPlanPrices(EventInvitePlan::cases(), $localizedPrices, $priceService) : collect(),
            'eventInviteUsage' => $eventInvitesEnabled ? $eventInviteQuotaService->getUsage($user) : null,
            'oneTimePaymentEnabled' => (bool) config('services.stripe.one_time_payment_enabled'),
            'requiresConsent' => app(WithdrawalRefundService::class)->requiresImmediatePerformanceConsent($user),
            'withdrawalWindowDays' => EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS,
        ]);
    }

    /**
     * @param  list<PurchasablePlan>  $plans
     * @param  array<string, array{amount: int, currency: string}|null>  $localizedPrices  Price ID szerint
     * @return Collection<string, ?string>
     */
    private function localizedPlanPrices(array $plans, array $localizedPrices, LocalizedPriceService $priceService): Collection
    {
        return collect($plans)->mapWithKeys(function (PurchasablePlan $plan) use ($localizedPrices, $priceService) {
            $priceId = $plan->stripePriceId();
            $localized = $priceId ? ($localizedPrices[$priceId] ?? null) : null;

            return [
                $plan->value => $localized
                    ? $priceService->formatAmount($localized['amount'], $localized['currency'])
                    : null,
            ];
        });
    }

    /**
     * Checkout indítása előtt megköveteljük a kitöltött számlázási címet
     * (lásd BillingAccount::hasCompleteBillingDetails()) - enélkül a
     * sikeres Stripe fizetés után az InvoiceService::createPendingInvoice()
     * MissingBillingDetailsException-t dobna, tehát a user fizetett volna,
     * de számlát nem kapott volna róla. Hiányos adat esetén a /billing
     * oldalra irányítjuk, a szándékolt checkout-ot pedig a session-ben
     * megőrizzük - BillingController::update() ennek alapján folytatja a
     * checkout-ot, miután elmentette a hiányzó adatokat.
     */
    private function redirectToBillingIfIncomplete(array $intent): ?RedirectResponse
    {
        $billingAccount = auth()->user()->billingAccount;

        if ($billingAccount && $billingAccount->hasCompleteBillingDetails()) {
            return null;
        }

        session(['checkout_intent' => $intent]);

        return redirect()->route('billing.edit')->with('info', __('billing.address_required_before_checkout'));
    }

    /**
     * Stripe Tax bekapcsolása egy ÚJ Checkout Session-ön - lásd
     * config('services.stripe.automatic_tax_enabled') docblockja: amíg ez
     * a kapcsoló ki van kapcsolva (alapértelmezetten, amíg a Stripe fiókban
     * nincs ténylegesen beállítva a Tax), üres tömböt ad vissza, tehát a
     * checkout PONTOSAN úgy viselkedik, mint korábban.
     *
     * Csak ÚJ Checkout Session-öket indító hívásoknál kell meghívni
     * (checkoutCharge / newSubscription()->checkout()) - a swapAndInvoice()
     * ág (meglévő előfizetés csomagváltása) nem Checkout Session-ön megy
     * keresztül, és a Stripe a subscription objektumon már beállított
     * automatic_tax-ot amúgy is átviszi a swap utáni megújító számlákra.
     *
     * A Stripe Tax a Customer címe alapján adóz: ez a számlázási cím (lásd
     * User::stripeAddress()), amit itt a meglévő ügyfélre is átviszünk. A
     * Checkout nem kér külön címet - korábban kért
     * (billing_address_collection), és az eltérhetett a számla címétől.
     *
     * @return array{automatic_tax?: array{enabled: true}}
     *
     * @throws ApiErrorException
     */
    private function taxCheckoutOptions(User $user): array
    {
        if (! config('services.stripe.automatic_tax_enabled')) {
            return [];
        }

        $user->syncStripeAddress();

        return ['automatic_tax' => ['enabled' => true]];
    }

    /**
     * Az ÚJ előfizetést indító Checkout Session pénzneme - a user
     * számlázási cím szerinti pénznemét (LocalizedPriceService::
     * currencyForUser(), lásd ott a prioritási sorrendet: számlázási cím
     * országa > földrajzi helyzet) csak akkor adjuk át a Stripe-nak, ha a
     * kért Price-on ténylegesen létezik ehhez tartozó currency_option
     * (lásd LocalizedPriceService::localizedPrice() - a "currency" mező
     * ilyenkor a ténylegesen elérhető pénznemre esik vissza, ha a kívánt
     * nem elérhető) - egy nem támogatott pénznem explicit átadása a Stripe
     * API-t hibáztatná ("This currency is not enabled for this price"), a
     * Checkout Session `currency` mezőjének EGYSZERŰEN KIHAGYÁSA viszont a
     * Price saját alap-pénznemére (nálunk mindig HUF) esik vissza - tehát
     * ez a metódus soha nem "romlik el", legrosszabb esetben csak nem ad
     * currency override-ot.
     */
    private function checkoutCurrencyOptions(LocalizedPriceService $priceService, User $user, string $priceId): array
    {
        $localized = $priceService->localizedPrice($priceId, $priceService->currencyForUser($user));

        if (! $localized) {
            return [];
        }

        return ['currency' => strtolower($localized['currency'])];
    }

    public function checkoutOneTime(Request $request, PaymentRecordService $paymentRecordService): RedirectResponse
    {
        abort_unless(config('services.stripe.one_time_payment_enabled'), 404);

        if ($redirect = $this->redirectToBillingIfIncomplete(['type' => 'one_time'])) {
            return $redirect;
        }

        $user = auth()->user();

        try {
            $paymentRecord = $paymentRecordService->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME, $this->locationEvidenceAttributes());

            $checkout = $user->checkoutCharge(
                2000, // TODO: valós termék/ár - egyenlőre csak dummy összeg (fillérben/legkisebb egységben)
                __('payment.dummy_product_name'),
                1,
                array_merge($this->taxCheckoutOptions($user), [
                    'success_url' => route('payment.success', ['payment_record_id' => $paymentRecord->id]),
                    'cancel_url' => route('payment.cancel', ['payment_record_id' => $paymentRecord->id]),
                    'metadata' => [
                        'payment_record_id' => $paymentRecord->id,
                        'user_id' => $user->id,
                    ],
                ])
            );

            return $checkout->redirect();

        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('payment.choose')->with('error', __('payment.checkout_failed'));

        } catch (Exception $e) {
            report($e);

            return redirect()->route('payment.choose')->with('error', __('payment.checkout_failed_unexpected'));
        }
    }

    /**
     * Előfizetés indítása/váltása egy csomagra - a match-keret
     * (SubscriptionPlan) ÉS az esemény-meghívás keret (EventInvitePlan)
     * IS ugyanezen a generikus úton megy, lásd checkoutPlan().
     */
    public function checkoutSubscription(CheckoutSubscriptionRequest $request, PaymentRecordService $paymentRecordService, LocalizedPriceService $priceService): RedirectResponse
    {
        return $this->checkoutPlan($request, $paymentRecordService, $priceService);
    }

    /**
     * Ugyanaz, mint checkoutSubscription(), csak az esemény-meghívás
     * csomagokra (EventInvitePlan) - lásd checkoutPlan(). Alapból kikapcsolt
     * (404), amíg az esemény-funkció nincs kész - lásd config/services.php
     * stripe.event_invites_enabled.
     */
    public function checkoutEventInviteSubscription(CheckoutEventInviteSubscriptionRequest $request, PaymentRecordService $paymentRecordService, LocalizedPriceService $priceService): RedirectResponse
    {
        return $this->checkoutPlan($request, $paymentRecordService, $priceService);
    }

    /**
     * A fizetési rekordra kerülő bizonyíték arról, hogy a (jogszabályi elállási joggal rendelkező)
     * user kifejezetten kérte a szolgáltatás azonnali megkezdését, és tudomásul vette az arányos
     * díjat (2011/83/EU 8. cikk (8), 14. cikk (3)): a kipipálás időpontja és a megrendelt csomag
     * neve (ezt kapja meg a user a visszaigazoló levélben is, lásd
     * ImmediatePerformanceConfirmationNotification). Akit az elállás nem illet meg, annál nincs mit rögzíteni.
     *
     * @return array{immediate_performance_acknowledged_at?: string, immediate_performance_plan?: string}
     */
    private function immediatePerformanceAttributes(bool $requiresConsent, string $planLabel): array
    {
        if (! $requiresConsent) {
            return [];
        }

        return [
            'immediate_performance_acknowledged_at' => now()->toIso8601String(),
            'immediate_performance_plan' => $planLabel,
        ];
    }

    /**
     * A fizetési rekordra kerülő helybizonyíték: a checkout indításakor a
     * megbízható edge által felismert ország (IP-alapú). A számla ezt kapja
     * ip_country-ként (lásd CreatePendingInvoiceJob), a napi egyeztetés pedig
     * a számlázási cím országával veti össze (lásd InvoiceReconciliationService::
     * locationEvidenceMismatches()). Felismert ország nélkül nincs mit rögzíteni.
     *
     * @return array{request_country?: string}
     */
    private function locationEvidenceAttributes(): array
    {
        $country = app(LegalComplianceService::class)->detectedRequestCountry();

        return $country === null ? [] : ['request_country' => $country];
    }

    /**
     * Közös checkout-logika BÁRMELYIK App\Contracts\PurchasablePlan-t
     * implementáló csomag-enumhoz (jelenleg: SubscriptionPlan és
     * EventInvitePlan) - így egy harmadik csomag-létra hozzáadásakor csak
     * egy új enumot + egy vékony public wrapper metódust kell írni, ezt a
     * ~60 soros folyamatot nem kell megismételni.
     *
     * - Ha a usernek még nincs aktív előfizetése (a $planClass::subscriptionType()
     *   Cashier subscription "type"-jából): normál Stripe Checkout Session-ön
     *   megy keresztül (mint egy vadonatúj előfizetés).
     * - Ha már van aktív előfizetése: NEM új checkout-ot indítunk, hanem a meglévő
     *   Stripe subscription-t swapAndInvoice()-oljuk az új price-ra - ez a Stripe
     *   oldalán azonnal (időarányosan) leszámlázza/megterheli a két csomag ár-
     *   különbözetét ahelyett, hogy a teljes új árat levonná.
     * - Kisebb vagy azonos csomagra váltás nem engedélyezett (ehhez elsőbb le
     *   kell mondani a jelenlegi előfizetést - lásd SubscriptionController::cancel(),
     *   ami JELENLEG csak a "default" típusú előfizetésre készült - lásd a
     *   metódus docblockja a bővítendő TODO-ért, ha az event_invites
     *   előfizetéshez is kell önkiszolgáló lemondás/visszatérítés).
     *
     * A csomag-enumot ($request->planClass()) és az "intent" nevét
     * ($request->intentType()) a CheckoutPlanRequest adja a route-ból; az
     * intent a BillingController::update()-nek szól: ha a checkout a
     * hiányos számlázási cím miatt megszakad, ebből tudja, melyik konkrét
     * checkout-metódust hívja vissza a cím elmentése után (lásd
     * redirectToBillingIfIncomplete()) - ez SZÁNDÉKOSAN nem ugyanaz, mint
     * a planClass()::subscriptionType() Cashier-típusa, mert ez utóbbi a
     * Stripe-oldali adatmodellt azonosítja, az intentType pedig a
     * kontroller-oldali "hova térjek vissza" döntést.
     */
    private function checkoutPlan(CheckoutPlanRequest $request, PaymentRecordService $paymentRecordService, LocalizedPriceService $priceService): RedirectResponse
    {
        $user = auth()->user();
        $planClass = $request->planClass();
        $intentType = $request->intentType();
        $validated = $request->validated();

        $requestedPlan = $planClass::from($validated['plan']);
        $priceId = $requestedPlan->stripePriceId();

        // Az "azonnali teljesítés" kérése (lásd immediatePerformanceAttributes()) a
        // checkbox-os módban kötelező. Névvel ellátott hibacsomagba (a $intentType)
        // kerül, mert a két csomag-létra külön panelje külön mutatja a hibát.
        $requiresConsent = $request->requiresImmediatePerformanceConsent();
        $performanceAttributes = $this->immediatePerformanceAttributes($requiresConsent, $requestedPlan->label());

        // A számlázási címhez tett kitérő alatt ez őrzi meg a kérést (lásd BillingController::update()).
        $intent = ['type' => $intentType, 'plan' => $requestedPlan->value]
            + ($requiresConsent ? ['immediate_performance' => true] : []);

        if (! $priceId) {
            return redirect()->route('payment.choose')->with('error', __('payment.plan_not_configured'));
        }

        $subscriptionType = $planClass::subscriptionType();

        // Userenként és típusonként egyszerre egy checkout: a dupla kattintás
        // vagy a két fülről indított kérés sorban fut. A második már a frissen
        // váltott csomagot, illetve az első által nyitott Checkout Session-t
        // látja, így nem fut le kétszer a csomagváltás és nem indul második
        // előfizetés.
        try {
            return Cache::lock("checkout_plan:{$user->id}:{$subscriptionType}", self::CHECKOUT_LOCK_SECONDS)
                ->block(self::CHECKOUT_LOCK_WAIT_SECONDS, fn (): RedirectResponse => $this->checkoutPlanWhileLocked(
                    $user, $paymentRecordService, $priceService, $planClass, $requestedPlan, $priceId, $intent, $performanceAttributes,
                ));
        } catch (LockTimeoutException) {
            return redirect()->route('payment.choose')->with('error', __('payment.subscription_start_failed_unexpected'));
        }
    }

    /**
     * Lásd checkoutPlan() - a zár alatt futó rész.
     *
     * @param  class-string<PurchasablePlan>  $planClass
     * @param  array<string, mixed>  $intent
     * @param  array<string, string>  $performanceAttributes
     */
    private function checkoutPlanWhileLocked(User $user, PaymentRecordService $paymentRecordService, LocalizedPriceService $priceService, string $planClass, PurchasablePlan $requestedPlan, string $priceId, array $intent, array $performanceAttributes): RedirectResponse
    {
        // Az előfizetéseket a zár megszerzése UTÁN, az írási kapcsolatról
        // olvassuk újra: a kérés elején (pl. middleware-ben) betöltött
        // reláció, illetve a replika még a megelőző, egyidejű kérés előtti
        // állapotot mutathatja.
        $user->setRelation('subscriptions', $user->subscriptions()->useWritePdo()->get());

        $currentPlan = $planClass::forUser($user);
        $subscriptionType = $planClass::subscriptionType();
        $subscription = $user->subscription($subscriptionType);

        // Van már aktív előfizetése -> csomagváltás a meglévőn, nem új checkout.
        if ($subscription && $subscription->valid()) {
            // Jellemzően dupla kattintás második kérése: az első már átváltott.
            if ($requestedPlan === $currentPlan) {
                return redirect()->route('payment.choose')->with('info', __('payment.plan_already_active', ['plan' => $requestedPlan->label()]));
            }

            if (! $requestedPlan->isHigherTierThan($currentPlan)) {
                return redirect()->route('payment.choose')->with(
                    'error',
                    __('payment.downgrade_not_allowed')
                );
            }

            if ($redirect = $this->redirectToBillingIfIncomplete($intent)) {
                return $redirect;
            }

            // A swap() a lemondott (türelmi időszakos) előfizetés lemondását
            // pending_if_incomplete mellett nem vonja vissza - lásd lent.
            $wasOnGracePeriod = $subscription->onGracePeriod();
            $swapStartedAt = now();

            // pending_if_incomplete: a Stripe csak akkor váltja át az
            // előfizetést, ha a különbözet levonása sikerült. Korábban
            // (default_incomplete) a váltás a fizetés előtt érvénybe lépett:
            // elutasított kártyánál vagy 3D Secure-nál a helyi ár már az új
            // csomagé lett, az állapot past_due, így a user a már kifizetett
            // csomagját is elveszítette (Free-re esett), a Stripe pedig a
            // drágább áron folytatta volna, a dobott IncompletePayment-et pedig
            // semmi nem kapta el (500-as oldal).
            try {
                $subscription->pendingIfPaymentFails()->swapAndInvoice($priceId);
            } catch (IncompletePayment $e) {
                return $this->redirectToPlanChangePayment($e->payment);
            } catch (ApiErrorException|SubscriptionUpdateFailure $e) {
                report($e);

                return redirect()->route('payment.choose')->with('error', __('payment.plan_change_failed'));
            }

            // A swap() a Stripe válaszából tölti a helyi árat: függő
            // (pending) váltásnál ez még a régi csomagé.
            $changeApplied = $subscription->stripe_price === $priceId;
            $changeRecord = $this->recordPlanChange($user, $subscription, $paymentRecordService, $changeApplied, $performanceAttributes, $swapStartedAt);

            if (! $changeApplied) {
                return $this->redirectToPlanChangePayment($this->latestPlanChangePayment($subscription));
            }

            // Lemondott, de még futó előfizetés csomagváltása visszavonja a
            // lemondást (ahogy korábban a Cashier swap()-ja is tette) - a
            // pending_if_incomplete mellett a Stripe ezt csak külön hívásban
            // fogadja el.
            if ($wasOnGracePeriod) {
                try {
                    $subscription->updateStripeSubscription(['cancel_at_period_end' => false]);
                } catch (ApiErrorException $e) {
                    report($e);
                }
            }

            if ($changeRecord !== null) {
                try {
                    app(WithdrawalRefundService::class)->sendImmediatePerformanceConfirmation($user, $changeRecord);
                } catch (Exception $e) {
                    report($e);
                }
            }

            return redirect()->route('payment.choose')->with(
                'success',
                __('payment.plan_change_success', ['plan' => $requestedPlan->label()])
            );
        }

        // Nincs (érvényes) aktív előfizetése -> új Stripe Checkout Session.
        if ($redirect = $this->redirectToBillingIfIncomplete($intent)) {
            return $redirect;
        }

        try {
            $this->cancelStaleSubscriptions($user, $subscriptionType);
        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('payment.choose')->with('error', __('payment.subscription_start_failed'));
        }

        try {
            if ($redirect = $this->resumeOpenCheckoutSession($user, $subscriptionType, $priceId)) {
                return $redirect;
            }

            $paymentRecord = $paymentRecordService->createPending($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, $performanceAttributes + $this->locationEvidenceAttributes());

            $checkout = $user->newSubscription($subscriptionType, $priceId)->checkout(array_merge(
                $this->taxCheckoutOptions($user),
                $this->checkoutCurrencyOptions($priceService, $user, $priceId),
                [
                    'success_url' => route('payment.success', ['payment_record_id' => $paymentRecord->id]),
                    'cancel_url' => route('payment.cancel', ['payment_record_id' => $paymentRecord->id]),
                    'metadata' => [
                        'payment_record_id' => $paymentRecord->id,
                        'user_id' => $user->id,
                        // A webhook ebből tudja, melyik nyitott session-bejegyzést
                        // kell törölnie (lásd App\Support\OpenCheckoutSession).
                        'subscription_type' => $subscriptionType,
                    ],
                ]
            ));

            $session = $checkout->asStripeCheckoutSession();
            OpenCheckoutSession::remember($user->id, $subscriptionType, $session->id, (string) $session->url, $priceId, (int) $session->expires_at);

            return $checkout->redirect();

        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('payment.choose')->with('error', __('payment.subscription_start_failed'));

        } catch (Exception $e) {
            report($e);

            return redirect()->route('payment.choose')->with('error', __('payment.subscription_start_failed_unexpected'));
        }
    }

    /**
     * A csomagváltás fizetési rekordja, a user azonnali teljesítésre vonatkozó
     * kérésével (lásd immediatePerformanceAttributes()). A Stripe által a
     * váltáshoz kiállított számlához kötött azonosítóval készül (lásd
     * PaymentRecordService::recordStripeInvoicePayment()): a kifizetett
     * összeget és a PaymentIntent-et a webhook (StripeWebhookController::
     * handleInvoicePaymentSucceeded()) ugyanebbe a sorba írja, akár előtte,
     * akár utána érkezik. A státuszt a meglévő sorban nem írjuk át, mert a
     * webhook "succeeded"-je a mérvadó.
     *
     * Ha a számla nem kérdezhető le, vagy a legutóbbi számla nem ehhez a
     * váltáshoz készült (nem csomagváltás miatti, vagy régebbi - pl. ha a
     * váltásról nem készült új számla), önálló rekord készül: a kérés így sem
     * vész el, és nem kerül egy másik fizetés rekordjába. Hiba nem akasztja
     * meg a csomagváltást.
     *
     * @param  array<string, string>  $performanceAttributes
     */
    private function recordPlanChange(User $user, Subscription $subscription, PaymentRecordService $paymentRecordService, bool $changeApplied, array $performanceAttributes, CarbonInterface $swapStartedAt): ?DynamoPaymentRecord
    {
        $status = $changeApplied ? PaymentRecordService::STATUS_SUCCEEDED : PaymentRecordService::STATUS_PENDING;
        $attributes = [
            'stripe_subscription_id' => $subscription->stripe_id,
            'stripe_customer_id' => $user->stripe_id,
        ] + $performanceAttributes + $this->locationEvidenceAttributes();

        $stripeInvoice = null;

        try {
            $latestInvoice = $subscription->asStripeSubscription(['latest_invoice'])->latest_invoice;

            // A Stripe és a saját óránk közti eltérésre egy perc ráhagyás.
            if ($latestInvoice !== null
                && ($latestInvoice->billing_reason ?? null) === 'subscription_update'
                && $latestInvoice->created >= $swapStartedAt->getTimestamp() - 60) {
                $stripeInvoice = $latestInvoice;
            }
        } catch (Exception $e) {
            report($e);
        }

        try {
            if ($stripeInvoice !== null) {
                return $paymentRecordService->recordStripeInvoicePayment(
                    $user->id,
                    $stripeInvoice->id,
                    Carbon::createFromTimestamp($stripeInvoice->created),
                    PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE,
                    $status,
                    $attributes,
                    overwriteStatus: false,
                );
            }

            return $paymentRecordService->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION_CHANGE, $status, $attributes);
        } catch (Exception $e) {
            report($e);

            return null;
        }
    }

    /**
     * A függőben maradt csomagváltás számlájának kifizetése (lásd
     * redirectToPlanChangePayment()) - null, ha nem kérdezhető le.
     */
    private function latestPlanChangePayment(Subscription $subscription): ?Payment
    {
        try {
            return $subscription->latestPayment();
        } catch (ApiErrorException $e) {
            report($e);

            return null;
        }
    }

    /**
     * A csomagváltás nem lépett érvénybe, mert a különbözet levonása
     * megerősítést kér (3D Secure), vagy elbukott (pl. elutasított kártya): a
     * Stripe a váltást függőben tartja (pending update, legfeljebb 23 óráig),
     * a user a régi csomagján marad. A Cashier megerősítő oldalán
     * (cashier.payment) jóváhagyhatja, vagy másik kártyával fizetheti ki -
     * ekkor a Stripe végrehajtja a váltást, a csomagot a customer.subscription.
     * updated, a fizetési rekordot és a számlát az invoice.payment_succeeded
     * webhook intézi. A lemondott (türelmi időszakos) előfizetés ilyenkor
     * lemondva marad: a különbözetet csak a hátralévő időszakra fizeti meg.
     */
    private function redirectToPlanChangePayment(?Payment $payment): RedirectResponse
    {
        if ($payment === null || $payment->isCanceled()) {
            return redirect()->route('payment.choose')->with('error', __('payment.plan_change_payment_failed'));
        }

        if ($payment->isSucceeded() || $payment->isProcessing()) {
            return redirect()->route('payment.choose')->with('info', __('payment.checkout_processing'));
        }

        return redirect()->route('cashier.payment', [$payment->id, 'redirect' => route('payment.choose')]);
    }

    /**
     * Új előfizetés indítása előtt lemondja az ugyanilyen típusú, már nem
     * érvényes, de a Stripe-ban még élő előfizetést: a sikertelen megújítás
     * utánit (past_due), a behajthatatlant (unpaid) és a hiányost
     * (incomplete). Ezeknél a user Free csomagot lát, de a Stripe tovább
     * próbálja beszedni a nyitott számlát - ha a régi kártya közben újra
     * működött, a régi előfizetés is újraindult, és a user két előfizetésért
     * fizetett (a dupla előfizetés jelzése csak létrehozáskor futott, amikor a
     * régi még nem volt érvényes). A nyitott számláját érvénytelenítjük, hogy
     * utólag se legyen kifizethető egy már megszűnt előfizetésért; ennek
     * hibája nem akasztja meg az új előfizetést (a lemondás után a Stripe már
     * magától sem szedi be).
     *
     * @throws ApiErrorException ha a lemondás elhasal - ilyenkor nem indulhat új előfizetés
     */
    private function cancelStaleSubscriptions(User $user, string $subscriptionType): void
    {
        $staleStatuses = [StripeSubscription::STATUS_PAST_DUE, StripeSubscription::STATUS_UNPAID, StripeSubscription::STATUS_INCOMPLETE];

        $staleSubscriptions = $user->subscriptions
            ->where('type', $subscriptionType)
            ->filter(fn (Subscription $subscription): bool => in_array($subscription->stripe_status, $staleStatuses, true)
                && ! $subscription->valid()
                && ! $subscription->ended());

        foreach ($staleSubscriptions as $subscription) {
            $subscription->noProrate()->cancelNow();

            try {
                foreach (Cashier::stripe()->invoices->all(['subscription' => $subscription->stripe_id, 'status' => 'open'])->autoPagingIterator() as $openInvoice) {
                    Cashier::stripe()->invoices->voidInvoice($openInvoice->id);
                }
            } catch (ApiErrorException $e) {
                report($e);
            }
        }
    }

    /**
     * Ha a usernek már van nyitott Checkout Session-je erre az előfizetés-
     * típusra (lásd App\Support\OpenCheckoutSession), nem indítunk mellé
     * másodikat:
     * - ugyanarra a csomagra: visszaküldjük a meglévőre;
     * - már kifizette, de a webhook még nem dolgozta fel: nem indítunk újat,
     *   "feldolgozás alatt" üzenetet kap;
     * - másik csomagra: a régit lejártatjuk, és új indul (null);
     * - lejárt: új indul (null).
     *
     * @throws ApiErrorException
     */
    private function resumeOpenCheckoutSession(User $user, string $subscriptionType, string $priceId): ?RedirectResponse
    {
        $open = OpenCheckoutSession::find($user->id, $subscriptionType);

        if ($open === null) {
            return null;
        }

        $session = Cashier::stripe()->checkout->sessions->retrieve($open['id']);

        if ($session->status === 'complete') {
            return redirect()->route('payment.choose')->with('info', __('payment.checkout_processing'));
        }

        if ($session->status === 'open') {
            if ($open['price'] === $priceId) {
                return redirect()->away($open['url']);
            }

            Cashier::stripe()->checkout->sessions->expire($open['id']);
        }

        OpenCheckoutSession::forgetIfMatches($user->id, $subscriptionType, $open['id']);

        return null;
    }

    /**
     * A `payment_record_id` lekérdezési paraméter, ha szöveg: egy kézzel írt `?payment_record_id[]=x`
     * tömbje a típusos szolgáltatás-hívásoknál (és a nézetben) 500-at okozna.
     */
    private function paymentRecordIdFromQuery(Request $request): ?string
    {
        $id = $request->query('payment_record_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function history(Request $request, PaymentRecordService $paymentRecordService): Response
    {
        try {
            // getForUser() már natívan (DynamoDB ScanIndexForward=false) legújabb
            // elöl adja vissza a rekordokat - lásd PaymentRecordService docblockja.
            $payments = $paymentRecordService->getForUser(auth()->user()->id)->values();
        } catch (Exception $e) {
            report($e);
            $payments = collect();
            session()->flash('error', __('payment.history_load_failed'));
        }

        return response()->view('payment.history', compact('payments'));
    }

    public function success(Request $request): Response
    {
        return response()->view('payment.success', [
            'paymentRecordId' => $this->paymentRecordIdFromQuery($request),
            'fromHistory' => false,
        ]);
    }

    /**
     * A fizetési előzmények egy sorára kattintva ugyanaz a nézet (állapot-
     * ikon, üzenet, tranzakció-részletek), mint a Stripe-ról való
     * visszairányítás után - de a GA4 "purchase" eseményt NEM küldi újra
     * (lásd resources/js/payment-success.js), és a vissza gomb az
     * előzményekhez visz. Más user rekordjára 404.
     */
    public function showHistoryItem(string $paymentRecordId, PaymentRecordService $paymentRecordService): Response
    {
        abort_unless($paymentRecordService->findForUser(auth()->user()->id, $paymentRecordId), 404);

        return response()->view('payment.success', [
            'paymentRecordId' => $paymentRecordId,
            'fromHistory' => true,
        ]);
    }

    /**
     * JSON végpont a payment/success.blade.php kliens-oldali pollingjának
     * (resources/js/payment-success.js) - a webhook (checkout.session.completed/
     * expired) aszinkron dolgozza fel a checkout-ot, tehát a user simán a
     * "pending" rekord állapotával landolhat a success oldalon, mielőtt a
     * webhook lefutott volna (lásd /admin/docs/payment 1.4 pont). A
     * findForUser() a bejelentkezett user_id-val szűr, tehát más user
     * rekordjának id-jét megadva null jön vissza (404), nem a másik user
     * adata.
     */
    public function status(Request $request, PaymentRecordService $paymentRecordService, LocalizedPriceService $localizedPriceService): JsonResponse
    {
        $paymentRecordId = $this->paymentRecordIdFromQuery($request);
        $record = $paymentRecordId !== null ? $paymentRecordService->findForUser(auth()->user()->id, $paymentRecordId) : null;

        if (! $record) {
            return response()->json(['message' => __('payment.status_not_found')], 404);
        }

        return response()->json([
            'status' => $record->status,
            'label' => __('payment.status_labels.'.$record->status),
            'type' => $record->type,
            'typeLabel' => __('payment.type_labels.'.$record->type),
            // Csak 'succeeded'-nél töltődik ki (lásd StripeWebhookController::
            // handleCheckoutSessionCompleted()) - a payment-success.js GA4
            // "purchase" eventjéhez, ÉS a lenti tranzakció-részletek
            // megjelenítéséhez is kell.
            'amount' => $record->amount,
            'currency' => $record->currency,
            'amountFormatted' => ($record->amount !== null && $record->currency !== null)
                ? $localizedPriceService->formatAmount($record->amount, $record->currency)
                : null,
            'date' => $record->created_at,
            'dateFormatted' => $record->created_at
                ? Carbon::parse($record->created_at)->format('Y.m.d. H:i')
                : null,
            // A user-nek ténylegesen jelentőséggel bíró azonosítók (support-
            // megkeresésnél erre lehet hivatkozni) - mind csak a webhook
            // (StripeWebhookController::handleCheckoutSessionCompleted())
            // lefutása UTÁN töltődnek ki, 'pending' állapotban még null.
            'transactionId' => $record->stripe_payment_intent_id,
            'subscriptionId' => $record->stripe_subscription_id,
            'checkoutSessionId' => $record->stripe_checkout_session_id,
            'customerId' => $record->stripe_customer_id,
        ]);
    }

    /**
     * A user a Stripe Checkout oldaláról "vissza"/"mégse" gombbal ide landol,
     * mielőtt bármilyen fizetés megtörtént volna - a hozzá tartozó "pending"
     * rekordot itt zárjuk le "canceled"-re (lásd
     * PaymentRecordService::markCanceledIfPending()), hogy ne maradjon örökre
     * "pending" állapotban.
     */
    public function cancel(Request $request, PaymentRecordService $paymentRecordService): RedirectResponse
    {
        $paymentRecordId = $this->paymentRecordIdFromQuery($request);

        if ($paymentRecordId !== null) {
            try {
                $paymentRecordService->markCanceledIfPending(auth()->user()->id, $paymentRecordId);
            } catch (Exception $e) {
                report($e);
            }
        }

        return redirect()->route('payment.choose')->with('info', __('payment.checkout_cancelled'));
    }
}
