<?php

namespace App\Models;

use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Cashier\Subscription as CashierSubscription;

/**
 * A Cashier előfizetés-modellje, audit naplózással - lásd
 * AppServiceProvider (Cashier::useSubscriptionModel()). Az előfizetés
 * létrejötte, állapotváltozásai (stripe_status, ends_at - lemondás,
 * lejárat) és a csomagváltás (stripe_price) jellemzően a Stripe webhookból
 * jönnek - az audit source mezője ezt mutatja (web:cashier.webhook).
 */
class Subscription extends CashierSubscription
{
    use HasQueuedAudits;

    /**
     * A cache-elt csomag (lásd TieredPlan::cachedForUser()) minden
     * előfizetés-változásnál törlődik - checkout, csomagváltás, lemondás,
     * visszatérítés és a Stripe webhook szinkronja is ezen a modellen ír.
     */
    protected static function booted(): void
    {
        $forgetCachedPlans = function (Subscription $subscription): void {
            SubscriptionPlan::forgetCachedForUser((int) $subscription->user_id);
            EventInvitePlan::forgetCachedForUser((int) $subscription->user_id);
        };

        static::saved($forgetCachedPlans);
        static::deleted($forgetCachedPlans);
    }

    /**
     * chaperone(): a betöltött tételek "subscription" relációja ez a
     * példány lesz. Enélkül a Cashier SubscriptionItem::currentPeriodStart()/
     * currentPeriodEnd() (lásd VoluntaryRefundService::refundCurrentPeriod()) a tételből
     * újra lekérdezné ugyanezt az előfizetést és a userét.
     */
    public function items(): HasMany
    {
        return parent::items()->chaperone('subscription');
    }
}
