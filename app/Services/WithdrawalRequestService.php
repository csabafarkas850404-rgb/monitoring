<?php

namespace App\Services;

use App\Enums\SubscriptionPlan;
use App\Enums\WithdrawalRequestStatus;
use App\Jobs\CancelSubscriptionJob;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalReceivedNotification;
use App\Notifications\WithdrawalRequestedAdminNotification;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * A felhasználó "Elállok" gombja (Előfizetés oldal): elállási nyilatkozat
 * rögzítése. Maga a nyilatkozat az elállás - az előfizetés AZONNAL megszűnik
 * (időarányos jóváírás nélkül, a visszatérítést az admin számolja és utalja a
 * Visszatérítések oldalon, lásd AdminRefundController), a felhasználó e-mailben
 * visszaigazolást kap, az admin értesítést.
 *
 * Csak a "default" (meccs-csomag) előfizetésre és csak a szerződéskötéstől
 * számított EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS napon belül.
 */
class WithdrawalRequestService
{
    public function __construct(private readonly WithdrawalRefundService $refunds) {}

    /**
     * Az az előfizetés, amire a felhasználó most elállhat: érvényes, a határidőn belül
     * kötött, és még nincs rá nyilatkozat.
     */
    public function eligibleSubscription(User $user): ?Subscription
    {
        $subscription = $user->subscription('default');

        if (! $subscription || ! $subscription->valid() || $subscription->created_at === null) {
            return null;
        }

        // Csak annak, akit a jogszabály megillet (EU) - másnak a gomb sem jelenik meg.
        if (! $this->refunds->hasStatutoryRight($user)) {
            return null;
        }

        if ($subscription->created_at->lt(now()->subDays(EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS))) {
            return null;
        }

        if ($this->existingRequest($user, $subscription) !== null) {
            return null;
        }

        return $subscription;
    }

    public function existingRequest(User $user, Subscription $subscription): ?WithdrawalRequest
    {
        return WithdrawalRequest::where('user_id', $user->id)
            ->where('stripe_subscription_id', $subscription->stripe_id)
            ->latest('requested_at')
            ->first();
    }

    /**
     * A határidő utolsó napja (a szerződéskötéstől számítva).
     */
    public function deadline(Subscription $subscription): CarbonInterface
    {
        return $subscription->created_at->copy()->addDays(EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS);
    }

    /**
     * Rögzíti a nyilatkozatot, lemondja az előfizetést, (jogszabályi joggal rendelkezőnél)
     * visszatéríti a visszajáró összeget, és értesít. A nyilatkozat
     * akkor is érvényes és rögzített, ha a Stripe-lemondás elhasal (ilyenkor a
     * kérelem megjegyzésében és az admin értesítésében jelezzük, hogy kézzel kell lemondani).
     *
     * Előfizetésenként egy nyilatkozat lehet (unique: user_id + stripe_subscription_id).
     * A hívó eligibleSubscription()-ellenőrzése egyidejű kérések (dupla kattintás, két fül)
     * ellen nem véd: mindkettő a nyilatkozat előtti állapotot látja. Ilyenkor a második
     * INSERT a unique megszorításon elbukik, és a már rögzített nyilatkozatot adjuk vissza -
     * lemondás, visszatérítés és értesítés nélkül, így nem indul második visszautalás (amit a
     * kérelem id-jét tartalmazó Stripe idempotency key nem szűrne ki).
     */
    public function submit(User $user, Subscription $subscription): WithdrawalRequest
    {
        $periodStart = null;
        $periodEnd = null;

        try {
            $periodStart = $subscription->currentPeriodStart();
            $periodEnd = $subscription->currentPeriodEnd();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $request = WithdrawalRequest::create([
                'user_id' => $user->id,
                'stripe_subscription_id' => $subscription->stripe_id,
                'plan_label' => SubscriptionPlan::forUser($user)->label(),
                'contract_started_at' => $subscription->created_at,
                'requested_at' => now(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'status' => WithdrawalRequestStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Az írási kapcsolatról: a sikertelen INSERT nem kapcsolja be a
            // sticky-t, a replikáról a frissen beírt sor még hiányozhat.
            return WithdrawalRequest::useWritePdo()
                ->where('user_id', $user->id)
                ->where('stripe_subscription_id', $subscription->stripe_id)
                ->firstOrFail();
        }

        // Ha a lemondás elhasal, a CancelSubscriptionJob újrapróbálja: a
        // visszatérítés (lent) ettől függetlenül megy, és korábban az előfizetés
        // ilyenkor tovább futott, a következő hónapban újra terhelt.
        try {
            $subscription->noProrate()->cancelNow();
        } catch (ApiErrorException $e) {
            report($e);
            $request->update(['note' => 'A Stripe-előfizetés lemondása nem sikerült, a háttérben újrapróbáljuk - ha a hibajelentő jelzi, hogy végleg elhasalt, kézzel kell lemondani.']);
            CancelSubscriptionJob::dispatch($subscription->id);
        }

        // A jogszabály által biztosított elállásnál a visszajáró összeget (arányos rész, vagy ha
        // nincs rögzített azonnali teljesítés kérés, a teljes összeg) azonnal, admin nélkül
        // visszautaljuk (kivéve az ismételt vásárlót és ha nincs visszatéríthető számla / a
        // Stripe elutasítja: ilyenkor a kérelem admin-feldolgozásra vár, megjegyzéssel).
        if ($this->refunds->shouldRefundAutomatically($user)) {
            // A kérelem friss sora, és ugyanaz a user-példány, aminek a
            // számlázási fiókja (az országhoz) már be van töltve - a
            // refund() így nem tölti be újra a usert és a fiókját. A
            // kérelem állapotát a refund() ezen a példányon frissíti.
            $request->refresh()->setRelation('user', $user);
            $this->refunds->refund($request);
        }

        $user->notify(new WithdrawalReceivedNotification($request));

        $adminAddresses = array_filter((array) config('mail.error_addresses', []));

        if ($adminAddresses !== []) {
            Notification::route('mail', $adminAddresses)->notify(new WithdrawalRequestedAdminNotification($request));
        }

        return $request;
    }
}
