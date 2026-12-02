<?php

namespace App\Services;

use App\Contracts\PurchasablePlan;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Subscription;
use Throwable;

/**
 * A user csomagjának CSAK OLVASHATÓ összefoglalója a mobil API-hoz
 * (Api\SubscriptionController): az aktuális csomag, az állapot és a
 * megújulás / megszűnés dátuma. Az appban nincs fizetés, ezért ár, checkout,
 * portál- vagy vásárlási link sosem kerül bele (a webes SubscriptionController
 * ezeket a Stripe-ból és a LocalizedPriceService-ből állítja elő, itt nincs rá
 * szükség).
 *
 * Egyetlen külső hívás van: a megújulás dátuma (renews_at) a Stripe-előfizetés
 * tételéből jön (Cashier currentPeriodEnd()), mert az adatbázisban nincs róla
 * mező. Az eredményt előfizetésenként cache-eljük (RENEWAL_CACHE_SECONDS), a
 * Stripe-hiba nem bukhatja a végpontot: ilyenkor renews_at null, és a hibát
 * rövid ideig (RENEWAL_FAILURE_CACHE_SECONDS) jegyezzük meg, hogy egy Stripe-
 * kiesés ne indítson kérésenként újabb hívást.
 */
class SubscriptionOverviewService
{
    private const int RENEWAL_CACHE_SECONDS = 3600;

    private const int RENEWAL_FAILURE_CACHE_SECONDS = 60;

    /**
     * @return array<string, mixed>
     */
    public function overviewFor(User $user): array
    {
        $subscription = $user->subscription(SubscriptionPlan::subscriptionType());

        // Az áttekintő cache-olvasásai (a csomag, a megújulási dátum) egy
        // Redis-körben (MGET) a memóba - a lenti olvasások onnan jönnek.
        Cache::memo()->many([
            SubscriptionPlan::planCacheKey($user->id),
            ...collect([$subscription])->filter()->map(fn (Subscription $item): string => $this->renewalCacheKey($item))->all(),
        ]);

        $plan = SubscriptionPlan::cachedForUser($user);

        return [
            'plan' => $this->planSummary($plan),
            ...$this->stateOf($subscription, $plan),
        ];
    }

    /**
     * @return array{key: string, label: string}
     */
    private function planSummary(PurchasablePlan $plan): array
    {
        return ['key' => $plan->value, 'label' => $plan->label()];
    }

    /**
     * Az állapot: 'none' (nincs fizetős csomag), 'active' (fut és megújul),
     * 'ending' (lemondva, a hozzáférés a számlázási időszak végéig tart:
     * ends_at). A renews_at csak aktív előfizetésnél van.
     *
     * @return array{status: string, renews_at: ?string, ends_at: ?string}
     */
    private function stateOf(?Subscription $subscription, PurchasablePlan $plan): array
    {
        if ($subscription === null || $plan->value === 'free' || ! $subscription->valid()) {
            return ['status' => 'none', 'renews_at' => null, 'ends_at' => null];
        }

        if ($subscription->onGracePeriod()) {
            return ['status' => 'ending', 'renews_at' => null, 'ends_at' => $subscription->ends_at?->toIso8601String()];
        }

        return ['status' => 'active', 'renews_at' => $this->renewalDate($subscription)?->toIso8601String(), 'ends_at' => null];
    }

    private function renewalDate(Subscription $subscription): ?CarbonInterface
    {
        $key = $this->renewalCacheKey($subscription);
        $cached = Cache::memo()->get($key);

        if ($cached !== null) {
            return $cached === 0 ? null : now()->setTimestamp($cached);
        }

        try {
            $renewal = $subscription->currentPeriodEnd();
        } catch (Throwable $e) {
            report($e);
            Cache::memo()->put($key, 0, self::RENEWAL_FAILURE_CACHE_SECONDS);

            return null;
        }

        Cache::memo()->put($key, $renewal?->getTimestamp() ?? 0, self::RENEWAL_CACHE_SECONDS);

        return $renewal;
    }

    private function renewalCacheKey(Subscription $subscription): string
    {
        return 'subscription_renewal:'.$subscription->stripe_id;
    }
}
