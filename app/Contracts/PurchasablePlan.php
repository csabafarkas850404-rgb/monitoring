<?php

namespace App\Contracts;

use App\Models\User;

/**
 * Közös szerződés a Cashier-előfizetésen keresztül vásárolható csomag-enumok
 * között (jelenleg: App\Enums\SubscriptionPlan - match-keret, és
 * App\Enums\EventInvitePlan - esemény-meghívás keret) - ez teszi lehetővé,
 * hogy a PaymentController::checkoutPlan() EGYETLEN, generikus checkout-
 * folyamatot futtasson mindkettőhöz (Stripe Checkout Session új
 * előfizetéshez, swapAndInvoice() csomagváltáshoz), a konkrét enumot csak
 * paraméterként kapva - lásd ott a docblockot.
 *
 * Új vásárolható csomag-típus hozzáadásakor csak ezt az interfészt kell
 * implementálnia az új enumnak, a checkout-folyamatot nem kell megismételni.
 *
 * @property-read string $value a backed enum értéke
 *
 * @method static static from(string $value)
 */
interface PurchasablePlan
{
    /**
     * A Cashier subscriptions.type oszlopának értéke, amivel ez a csomag-
     * típus a felhasználóhoz kötött előfizetést azonosítja (lásd
     * $user->subscription($type)) - egy usernek egyszerre több, EGYMÁSTÓL
     * FÜGGETLEN típusú előfizetése is lehet (pl. egy "default" a match-
     * kerethez, egy "event_invites" az esemény-meghíváshoz).
     */
    public static function subscriptionType(): string;

    /**
     * A csomaghoz tartozó Stripe price ID - null, ha a csomag nem
     * vásárolható (pl. a "Free" szint, ami az aktív előfizetés hiányát
     * jelenti, nem egy valós Stripe price-ot).
     */
    public function stripePriceId(): ?string;

    /**
     * A csomag korábbi, lecserélt Stripe price ID-i (lásd config/services.php
     * 'legacy_plans'): a régi áron futó előfizetések ezekkel is a csomagot
     * kapják, de új checkout már nem indul velük.
     *
     * @return list<string>
     */
    public function legacyStripePriceIds(): array;

    public function label(): string;

    /**
     * Csomagok sorrendje kicsitől a nagyig - ez dönti el, hogy egy váltás
     * upgrade-nek vagy downgrade-nek/azonos szintnek számít.
     */
    public function sortOrder(): int;

    public function isHigherTierThan(PurchasablePlan $other): bool;

    /**
     * A /payment oldalon "ajánlott" jelölést kap - jelenleg mindkét
     * csomag-létránál a Premium szint.
     */
    public function isRecommended(): bool;

    /**
     * A ténylegesen megvásárolható (Stripe price ID-vel rendelkező)
     * csomagok, a "Free" szint nélkül.
     *
     * @return list<static>
     */
    public static function purchasable(): array;

    /**
     * A user aktuális csomagja az aktív Cashier-előfizetés (subscriptionType())
     * Stripe price ID-ja alapján - előfizetés hiányában (vagy be nem
     * azonosítható price ID esetén) a "Free" szintet adja vissza.
     */
    public static function forUser(User $user): static;

    public static function fromStripePrice(?string $priceId): ?static;

    /**
     * Az összes felismert (aktuális és korábbi) price ID ezen a csomag-létrán.
     *
     * @return list<string>
     */
    public static function knownStripePriceIds(): array;
}
