<?php

namespace App\Http\Controllers;

use App\Contracts\PurchasablePlan;
use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;
use App\Enums\VoluntaryRefundOutcome;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\LocalizedPriceService;
use App\Services\PaymentRecordService;
use App\Services\VoluntaryRefundService;
use App\Services\WithdrawalRequestService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A meglévő (aktív) előfizetés kezelése - lemondás és önkéntes visszatérítés
 * kérése. Az előfizetés LÉTREHOZÁSA/VÁLTÁSA (Checkout Session indítása, ill.
 * meglévő előfizetés csomagváltása swapAndInvoice()-zal) a PaymentController-ben
 * van, mert az a fizetési/checkout folyamat része - ez itt kifejezetten a "már
 * fut az előfizetésem, mit tehetek vele" self-service felület.
 */
class SubscriptionController extends Controller
{
    public function index(LocalizedPriceService $priceService, WithdrawalRequestService $withdrawals): Response
    {
        $user = auth()->user();
        $subscription = $user->subscription('default');
        $currentPlan = SubscriptionPlan::forUser($user);
        $hasActiveSubscription = $subscription && $subscription->valid();
        $onGracePeriod = $hasActiveSubscription && $subscription->onGracePeriod();
        $currentPlanPrice = $this->formattedPlanPrice($currentPlan, $priceService, $user);

        // Az event_invites egy a "default"-tól (meccs-csomag) teljesen
        // független Cashier subscription "type" (lásd EventInvitePlan
        // docblockja) - itt csak MEGJELENÍTVE, a lemondás/visszatérítés
        // (cancel()/refund() lentebb) továbbra is csak a "default"
        // csomaghoz van bekötve; az event_invites előfizetés kezelése a
        // "Fizetési mód kezelése" gombbal elért Stripe portálon keresztül
        // történik (az MINDEN, a customerhez tartozó előfizetést listáz,
        // type-tól függetlenül).
        $eventInviteSubscription = $user->subscription(EventInvitePlan::subscriptionType());
        $currentEventInvitePlan = EventInvitePlan::forUser($user);
        $hasActiveEventInviteSubscription = $eventInviteSubscription && $eventInviteSubscription->valid();
        $onEventInviteGracePeriod = $hasActiveEventInviteSubscription && $eventInviteSubscription->onGracePeriod();

        // Kikapcsolt esemény-meghívó csomagoknál (lásd config/services.php
        // stripe.event_invites_enabled) a kártya rejtett - kivéve, ha a usernek
        // már van aktív event_invites előfizetése: azt továbbra is kezelnie
        // kell tudni (Stripe portál).
        $showEventInvites = config('services.stripe.event_invites_enabled') || $hasActiveEventInviteSubscription;
        $currentEventInvitePlanPrice = $showEventInvites ? $this->formattedPlanPrice($currentEventInvitePlan, $priceService, $user) : null;

        // Az "Elállok" gomb (14 napon belül, még nem beadott nyilatkozat) és a legutóbbi
        // nyilatkozat állapota - lásd WithdrawalRequestService.
        $withdrawableSubscription = $withdrawals->eligibleSubscription($user);
        $withdrawalDeadline = $withdrawableSubscription ? $withdrawals->deadline($withdrawableSubscription) : null;
        $recentWithdrawal = WithdrawalRequest::where('user_id', $user->id)
            ->where('requested_at', '>=', now()->subDays(60))
            ->latest('requested_at')
            ->first();

        $hasStripeId = $user->hasStripeId();

        return response()->view('subscription.index', compact(
            'hasStripeId',
            'withdrawableSubscription', 'withdrawalDeadline', 'recentWithdrawal',
            'subscription', 'currentPlan', 'hasActiveSubscription', 'onGracePeriod', 'currentPlanPrice',
            'showEventInvites', 'eventInviteSubscription', 'currentEventInvitePlan', 'hasActiveEventInviteSubscription', 'onEventInviteGracePeriod', 'currentEventInvitePlanPrice'
        ));
    }

    /**
     * A jelenlegi csomag havidíja, ugyanazzal a lokalizált-ár logikával, mint
     * a /payment (csomagválasztó) oldalon - lásd PaymentController::
     * localizedPlanPrices() docblockja. Free csomagnál (nincs stripePriceId)
     * vagy sikertelen Stripe-lekérdezésnél (pl. STRIPE_SECRET nincs
     * beállítva lokálban) egyszerűen null-t ad vissza, ilyenkor a nézet nem
     * mutat árat - ugyanaz a "szándékosan nincs hardcode-olt fallback" elv,
     * mint ott.
     */
    private function formattedPlanPrice(PurchasablePlan $plan, LocalizedPriceService $priceService, User $user): ?string
    {
        $priceId = $plan->stripePriceId();

        if (! $priceId) {
            return null;
        }

        $localized = $priceService->localizedPrice($priceId, $priceService->currencyForUser($user));

        return $localized ? $priceService->formatAmount($localized['amount'], $localized['currency']) : null;
    }

    /**
     * Előfizetés lemondása - a Cashier Subscription::cancel() alapértelmezett
     * viselkedése szerint ez NEM szünteti meg azonnal a hozzáférést: a
     * `stripe_status` aktív marad, az `ends_at` a jelenlegi számlázási időszak
     * végére áll be, és a user csak akkor veszíti el a hozzáférést, amikor ez
     * az időpont elérkezik (a Stripe ekkor küldi a customer.subscription.deleted
     * webhookot, amit a StripeWebhookController már kezel).
     */
    public function cancel(PaymentRecordService $paymentRecordService): RedirectResponse
    {
        $user = auth()->user();
        $subscription = $user->subscription('default');

        if (! $subscription || ! $subscription->valid()) {
            return redirect()->route('subscription.index')->with('error', __('subscription.no_active_subscription'));
        }

        if ($subscription->onGracePeriod()) {
            return redirect()->route('subscription.index')->with(
                'info',
                __('subscription.already_cancelled_grace', ['date' => $subscription->ends_at->format('Y.m.d.')])
            );
        }

        try {
            $subscription->cancel();
        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('subscription.index')->with('error', __('subscription.cancel_failed'));
        }

        try {
            $paymentRecordService->log($user->id, PaymentRecordService::TYPE_SUBSCRIPTION, PaymentRecordService::STATUS_CANCELED, [
                'stripe_subscription_id' => $subscription->stripe_id,
                'stripe_customer_id' => $user->stripe_id,
            ]);
        } catch (Exception $e) {
            report($e);
        }

        return redirect()->route('subscription.index')->with(
            'success',
            __('subscription.cancelled', ['date' => $subscription->ends_at->format('Y.m.d.')])
        );
    }

    /**
     * A Stripe-hosztolt Billing Portal-ra irányít - itt tudja a user
     * önkiszolgálóan lecserélni a fizetési módját (kártyáját), letölteni a
     * Stripe-oldali számláit, vagy akár innen is lemondani az előfizetését.
     * Best practice: ezt a felületet Stripe hosztolja/PCI-kompatibilisen
     * kezeli, nem kell nekünk saját kártyaadat-kezelő UI-t építeni hozzá.
     *
     * Előfeltétel: a Stripe Dashboardon (teszt módban is) be kell kapcsolni
     * a Customer Portal-t (Settings > Billing > Customer portal), különben
     * a Stripe API hibát ad a session létrehozásakor.
     */
    public function portal(): RedirectResponse
    {
        $user = auth()->user();

        if (! $user->hasStripeId()) {
            return redirect()->route('subscription.index')->with(
                'info',
                __('subscription.no_payment_yet')
            );
        }

        try {
            return $user->redirectToBillingPortal(route('subscription.index'));
        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('subscription.index')->with('error', __('subscription.portal_failed'));
        }
    }

    /**
     * Önkéntes visszatérítés kérése - a számítást, a Stripe-visszautalást, a
     * helyesbítő számlát és az előfizetés lezárását a VoluntaryRefundService
     * végzi, itt csak az eredmény üzenete dől el.
     */
    public function refund(VoluntaryRefundService $voluntaryRefunds): RedirectResponse
    {
        [$type, $messageKey] = match ($voluntaryRefunds->refundCurrentPeriod(auth()->user())) {
            VoluntaryRefundOutcome::RepeatPurchaseBlocked => ['info', 'subscription.refund_repeat_blocked'],
            VoluntaryRefundOutcome::NoActiveSubscription => ['error', 'subscription.no_active_subscription_refund'],
            VoluntaryRefundOutcome::CalculationFailed => ['error', 'subscription.refund_calc_failed'],
            VoluntaryRefundOutcome::NothingToRefund => ['info', 'subscription.refund_zero'],
            VoluntaryRefundOutcome::AlreadyRefunded => ['info', 'subscription.refund_already_refunded'],
            VoluntaryRefundOutcome::InProgress => ['error', 'subscription.refund_process_failed'],
            VoluntaryRefundOutcome::StripeRefundFailed => ['error', 'subscription.refund_process_failed'],
            VoluntaryRefundOutcome::RefundedButCancelFailed => ['info', 'subscription.refund_partial_failure'],
            VoluntaryRefundOutcome::PartiallyRefunded => ['info', 'subscription.refund_partially_refunded'],
            VoluntaryRefundOutcome::Refunded => ['success', 'subscription.refund_success'],
        };

        return redirect()->route('subscription.index')->with($type, __($messageKey));
    }
}
