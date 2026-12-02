<?php

namespace App\Enums;

use App\Contracts\PurchasablePlan;
use App\Enums\Concerns\TieredPlan;

/**
 * Esemény-meghívás csomagok - a QR-kód alapú "hívj meg egy másik usert egy
 * eseményre" funkcióhoz tartozó havi/napi keret (lásd
 * App\Services\EventInviteQuotaService). Az esemény/meghívás DOMAIN-je maga
 * még nincs implementálva - lásd EventInviteQuotaService::reserveSlotForInvite()
 * docblockja a jövőbeli belépési pontról.
 *
 * Ez egy a App\Enums\SubscriptionPlan-től (match-keret) TELJESEN FÜGGETLEN
 * csomag-létra, saját Cashier subscription "type"-pal (lásd
 * subscriptionType()) - egy usernek egyszerre lehet mindkettőből aktív
 * előfizetése (pl. Standard match-csomag + Premium esemény-meghívás
 * csomag), a kettő nem zárja ki egymást.
 */
enum EventInvitePlan: string implements PurchasablePlan
{
    use TieredPlan;

    case Free = 'free';
    case Standard = 'standard';
    case Premium = 'premium';
    case Platinum = 'platinum';

    /**
     * Havi meghívás-keret - a Platinum SEM korlátlan (szándékosan van
     * felső határa, 100), a visszatérési típus (?int) csak azért maradt
     * nullable, hogy egy jövőbeli, TÉNYLEGESEN korlátlan szint (null)
     * bevezetése ne igényeljen szignatúra-változást.
     * FONTOS: ez a keret MINDKÉT irányban érvényes - a user ennyi embert
     * hívhat meg eseményre, DE ennyi eseményre hívható meg (lásd
     * EventInviteQuotaService "sent"/"received" számlálói).
     */
    public function monthlyInviteLimit(): ?int
    {
        return match ($this) {
            self::Free => 3,
            self::Standard => 10,
            self::Premium => 20,
            self::Platinum => 100,
        };
    }

    /**
     * Napi meghívás-keret - ugyanúgy mindkét irányban (küldött/kapott)
     * érvényes, lásd monthlyInviteLimit() docblockja.
     */
    public function dailyInviteLimit(): int
    {
        return match ($this) {
            self::Free => 1,
            self::Standard => 2,
            self::Premium => 3,
            self::Platinum => 5,
        };
    }

    /**
     * A csomaghoz tartozó Stripe price ID. A Free csomagnak nincs, mert az
     * nem egy vásárolható termék, hanem az aktív előfizetés hiányát jelenti.
     */
    public function stripePriceId(): ?string
    {
        return match ($this) {
            self::Free => null,
            self::Standard => config('services.stripe.event_invite_plans.standard'),
            self::Premium => config('services.stripe.event_invite_plans.premium'),
            self::Platinum => config('services.stripe.event_invite_plans.platinum'),
        };
    }

    public function legacyStripePriceIds(): array
    {
        return match ($this) {
            self::Free => [],
            self::Standard => config('services.stripe.legacy_event_invite_plans.standard', []),
            self::Premium => config('services.stripe.legacy_event_invite_plans.premium', []),
            self::Platinum => config('services.stripe.legacy_event_invite_plans.platinum', []),
        };
    }

    public static function subscriptionType(): string
    {
        return 'event_invites';
    }
}
