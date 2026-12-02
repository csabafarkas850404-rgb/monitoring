<?php

namespace App\Enums;

use App\Contracts\PurchasablePlan;
use App\Enums\Concerns\TieredPlan;

/**
 * Előfizetési csomagok. A "Free" nem tartozik valós Stripe előfizetéshez -
 * ez az az eset, amikor a usernek nincs aktív "default" subscription-je -
 * explicit csomagként kezeljük (nem null-ként), hogy a hívó oldalon ne
 * kelljen külön elágazni "nincs előfizetés" esetére.
 *
 * A csomagokhoz tartozó funkció-korlátok (keretek, jogosultságok) ide, ebbe az
 * enumba kerülnek új metódusként (pl. `monthlyProjectLimit()`), a hívó
 * oldalak pedig a SubscriptionPlan::cachedForUser($user)-en keresztül
 * olvassák őket.
 *
 * A PurchasablePlan implementálásával ez a checkout-folyamatban (lásd
 * PaymentController::checkoutPlan()) generikus úton fut; egy további,
 * független csomag-létra hozzáadása ugyanígy egy új enum.
 */
enum SubscriptionPlan: string implements PurchasablePlan
{
    use TieredPlan;

    case Free = 'free';
    case Standard = 'standard';
    case Premium = 'premium';
    case Platinum = 'platinum';

    /**
     * A csomaghoz tartozó Stripe price ID. A Free csomagnak nincs, mert az
     * nem egy vásárolható termék, hanem az aktív előfizetés hiányát jelenti.
     */
    public function stripePriceId(): ?string
    {
        return match ($this) {
            self::Free => null,
            self::Standard => config('services.stripe.plans.standard'),
            self::Premium => config('services.stripe.plans.premium'),
            self::Platinum => config('services.stripe.plans.platinum'),
        };
    }

    public function legacyStripePriceIds(): array
    {
        return match ($this) {
            self::Free => [],
            self::Standard => config('services.stripe.legacy_plans.standard', []),
            self::Premium => config('services.stripe.legacy_plans.premium', []),
            self::Platinum => config('services.stripe.legacy_plans.platinum', []),
        };
    }

    public static function subscriptionType(): string
    {
        return 'default';
    }
}
