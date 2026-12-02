<?php

namespace App\Enums;

use App\Contracts\PurchasablePlan;
use App\Enums\Concerns\TieredPlan;

/**
 * Előfizetési csomagok. A "Free" nem tartozik valós Stripe előfizetéshez -
 * ez az az eset, amikor a usernek nincs aktív "default" subscription-je -
 * explicit csomagként kezeljük (nem null-ként), hogy a hívó oldalon
 * (pl. MatchesService) ne kelljen külön elágazni "nincs előfizetés" esetére.
 *
 * A PurchasablePlan implementálásával ez a checkout-folyamatban (lásd
 * PaymentController::checkoutPlan()) ugyanazt a generikus utat használja,
 * mint az App\Enums\EventInvitePlan (esemény-meghívás keret) - lásd ott.
 */
enum SubscriptionPlan: string implements PurchasablePlan
{
    use TieredPlan;

    case Free = 'free';
    case Standard = 'standard';
    case Premium = 'premium';
    case Platinum = 'platinum';

    /**
     * Havi lájk-keret: a Felfedezés minden új lájkja és minden elfogadott
     * QR-meghívó egy egység (lásd MatchesService::likeUser()/
     * createMatchForUser()). A matchek száma nincs korlátozva. Null a
     * korlátlan keretet jelenti (Platinum).
     */
    public function monthlyLikeLimit(): ?int
    {
        return match ($this) {
            self::Free => 50,
            self::Standard => 500,
            self::Premium => 1500,
            self::Platinum => null,
        };
    }

    /**
     * Napi QR-kód (regisztrációs meghívó) generálási keret - lásd
     * App\Services\QrService. A havi kerettel (monthlyQrInvitationLimit())
     * ellentétben ez sosem korlátlan, hogy egy magasabb csomagú user se
     * tudjon egyetlen nap alatt szokatlanul sok meghívót kiküldeni.
     */
    public function dailyQrInvitationLimit(): int
    {
        return match ($this) {
            self::Free => 1,
            self::Standard => 2,
            self::Premium => 3,
            self::Platinum => 5,
        };
    }

    /**
     * Havi QR-kód (regisztrációs meghívó) generálási keret. Null a
     * korlátlan keretet jelenti (Platinum) - lásd monthlyLikeLimit()
     * docblockja ugyanerről a mintáról.
     */
    public function monthlyQrInvitationLimit(): ?int
    {
        return match ($this) {
            self::Free => 5,
            self::Standard => 15,
            self::Premium => 30,
            self::Platinum => null,
        };
    }

    /**
     * Választhat-e a user kézzel helyzetet (egy listás várost) a GPS-pozíciója
     * helyett - a Discover és a match-távolság ehhez képest számol, és a
     * többiek is ott látják (lásd UserLocationService::setManualLocation()).
     */
    public function canChangeLocation(): bool
    {
        return $this === self::Platinum;
    }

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
