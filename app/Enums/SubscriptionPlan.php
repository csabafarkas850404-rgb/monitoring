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

    /**
     * Monitoring: hány monitort hozhat létre a felhasználó (a szüneteltetettek is beleszámítanak).
     */
    public function monitorLimit(): int
    {
        return match ($this) {
            self::Free => 2,
            self::Standard => 10,
            self::Premium => 50,
            self::Platinum => 150,
        };
    }

    /**
     * Monitoring: hány egyedi ellenőrzést (saját állapot-végpontot) vehet fel egy monitorhoz.
     */
    public function customCheckLimit(): int
    {
        return match ($this) {
            self::Free => 1,
            self::Standard => 3,
            self::Premium => 10,
            self::Platinum => 25,
        };
    }

    /**
     * Monitoring: a legsűrűbb ellenőrzési gyakoriság másodpercben (a felkínált 60/180/300-ból ennél
     * ritkább vagy egyenlő választható).
     */
    public function minCheckIntervalSeconds(): int
    {
        return match ($this) {
            self::Free => 300,
            self::Standard => 180,
            self::Premium, self::Platinum => 60,
        };
    }

    /**
     * Monitoring: hány naponta fusson újra a weboldal-audit.
     */
    public function auditIntervalDays(): int
    {
        return match ($this) {
            self::Free => 7,
            self::Standard, self::Premium, self::Platinum => 1,
        };
    }

    /**
     * Monitoring: a sitemapből a főoldalon felül legfeljebb hány oldalt auditál (0: csak a főoldal).
     */
    public function auditSitemapPages(): int
    {
        return match ($this) {
            self::Free, self::Standard => 0,
            self::Premium => 50,
            self::Platinum => 200,
        };
    }

    /**
     * Monitoring: hány státuszoldalt hozhat létre (null: korlátlan).
     */
    public function statusPageLimit(): ?int
    {
        return match ($this) {
            self::Free, self::Standard => 1,
            self::Premium => 5,
            self::Platinum => null,
        };
    }

    /**
     * Monitoring: a nyers mérések megőrzési ideje napokban.
     */
    public function resultRetentionDays(): int
    {
        return match ($this) {
            self::Free => 7,
            self::Standard => 30,
            self::Premium => 90,
            self::Platinum => 365,
        };
    }

    /**
     * Monitoring: a használható riasztási csatornák típusai (App\Enums\AlertChannelType értékei).
     *
     * @return list<string>
     */
    public function allowedAlertChannelTypes(): array
    {
        return match ($this) {
            self::Free => ['email'],
            self::Standard => ['email', 'telegram', 'slack', 'discord'],
            self::Premium => ['email', 'telegram', 'slack', 'discord', 'webhook'],
            self::Platinum => ['email', 'telegram', 'slack', 'discord', 'webhook', 'sms'],
        };
    }

    /**
     * Monitoring: ügynökségi funkciók (ügyfélcsoportok, havi riport).
     */
    public function hasAgencyFeatures(): bool
    {
        return match ($this) {
            self::Free, self::Standard => false,
            self::Premium, self::Platinum => true,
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
