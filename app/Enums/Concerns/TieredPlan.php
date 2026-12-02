<?php

namespace App\Enums\Concerns;

use App\Contracts\PurchasablePlan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * A két csomag-létra (App\Enums\SubscriptionPlan, App\Enums\EventInvitePlan)
 * közös része - mindkettő ugyanaz a négy szint (Free, Standard, Premium,
 * Platinum), ugyanazzal a sorrenddel, címkével és a Cashier-előfizetésből
 * való feloldással. Korábban mindkét enum szó szerint ugyanezt a hét
 * metódust tartalmazta. Az enumok csak a saját keretüket, a Stripe price
 * ID-jukat és a subscriptionType()-ot adják meg (lásd App\Contracts\
 * PurchasablePlan).
 */
trait TieredPlan
{
    private const int PLAN_CACHE_TTL_SECONDS = 86400;

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Standard => 'Standard',
            self::Premium => 'Premium',
            self::Platinum => 'Platinum',
        };
    }

    /**
     * Csomagok sorrendje kicsitől a nagyig - ez dönti el, hogy egy váltás
     * upgrade-nek (nagyobb csomagra) vagy downgrade-nek (kisebbre/azonosra)
     * számít-e. A havi keret erre nem alkalmas, mert a korlátlan szint
     * kerete null, ami nem hasonlítható számként.
     */
    public function sortOrder(): int
    {
        return match ($this) {
            self::Free => 0,
            self::Standard => 1,
            self::Premium => 2,
            self::Platinum => 3,
        };
    }

    public function isHigherTierThan(PurchasablePlan $other): bool
    {
        return $this->sortOrder() > $other->sortOrder();
    }

    public function isRecommended(): bool
    {
        return $this === self::Premium;
    }

    /**
     * A ténylegesen megvásárolható (Stripe price ID-vel rendelkező) csomagok.
     *
     * @return list<self>
     */
    public static function purchasable(): array
    {
        return [self::Standard, self::Premium, self::Platinum];
    }

    /**
     * A user aktuális csomagja az aktív (subscriptionType() típusú) Cashier
     * subscription Stripe price ID-ja alapján. Előfizetés hiányában, vagy ha
     * a price ID nem azonosítható be egyik csomaghoz sem (pl. törölt/
     * átnevezett ár), Free-t ad vissza.
     */
    public static function forUser(User $user): static
    {
        $subscription = $user->subscription(static::subscriptionType());

        if (! $subscription || ! $subscription->active()) {
            return self::Free;
        }

        return self::fromStripePrice($subscription->stripe_price) ?? self::Free;
    }

    /**
     * A forUser() eredménye cache-elve (memón át, legfeljebb 1 napig): a
     * csomagot kérésenként többször és gyakran kérdezzük (lájk-keret,
     * Platinum kézi helyzet a helyzet-heartbeaten, QR-keret, esemény-meghívó
     * keret), a forUser() pedig minden alkalommal az előfizetés-sorokat
     * olvassa. Az előfizetés mentése/törlése (App\Models\Subscription
     * booted()) és a Stripe webhook (QrService::forgetCachedPlan()) törli. A
     * lejárat a lemondott/próbaidős előfizetés végénél nem lehet később, mert
     * az a sor változása nélkül is Free-re váltana.
     *
     * Pénzügyi döntéshez (checkout, elállás, fióktörlés) maradjon a forUser().
     */
    public static function cachedForUser(User $user): static
    {
        $cacheKey = static::planCacheKey($user->id);
        $cached = Cache::memo()->get($cacheKey);

        if ($cached instanceof static) {
            return $cached;
        }

        $plan = static::forUser($user);
        $subscription = $user->subscription(static::subscriptionType());
        $ttl = collect([$subscription?->ends_at, $subscription?->trial_ends_at])
            ->filter(fn ($moment) => $moment !== null && $moment->isFuture())
            ->map(fn ($moment) => $moment->getTimestamp() - now()->getTimestamp())
            ->push(self::PLAN_CACHE_TTL_SECONDS)
            ->min();

        Cache::memo()->put($cacheKey, $plan, max(1, $ttl));

        return $plan;
    }

    public static function forgetCachedForUser(int $userId): void
    {
        Cache::memo()->forget(static::planCacheKey($userId));
    }

    public static function planCacheKey(int $userId): string
    {
        return 'subscription_plan:'.static::subscriptionType().':'.$userId;
    }

    public static function fromStripePrice(?string $priceId): ?static
    {
        if (! $priceId) {
            return null;
        }

        foreach (self::cases() as $plan) {
            if ($plan->stripePriceId() === $priceId || in_array($priceId, $plan->legacyStripePriceIds(), true)) {
                return $plan;
            }
        }

        return null;
    }

    public static function knownStripePriceIds(): array
    {
        $priceIds = [];

        foreach (self::cases() as $plan) {
            array_push($priceIds, ...array_filter([$plan->stripePriceId()]), ...$plan->legacyStripePriceIds());
        }

        return array_values(array_unique($priceIds));
    }
}
