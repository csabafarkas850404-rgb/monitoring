<?php

namespace App\Services;

use App\Enums\AppealStatus;
use App\Models\User;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;

/**
 * Mi történik a felfüggesztett (lásd UserSafetyService::suspend()) user előfizetésével:
 *
 * - FELFÜGGESZTÉS ALATT a számlázás szünetel (Stripe pause_collection, a kimaradó számlák
 *   elvetve): a lezárt user nem fizet olyan szolgáltatásért, amit nem használhat, és nincs
 *   visszatérítési kérdés. A fellebbezés jóváhagyásakor (unsuspend()) a számlázás folytatódik.
 * - VÉGLEGES KIZÁRÁSKOR az előfizetés lemondásra kerül, a már kifizetett időszak díját NEM
 *   térítjük vissza (üzleti döntés, az ÁSZF-ben rögzítendő - lásd /admin/docs/todo). Végleges
 *   kizárás: az admin elutasítja a fellebbezést (AdminReportController::denyAppeal()), vagy a
 *   felfüggesztés config('moderation.suspension_cancel_after_days') napnál tovább tart úgy,
 *   hogy nincs elbírálandó fellebbezés (suspensions:cancel-subscriptions parancs).
 *
 * A törvényi 14 napos elállás ettől független (WithdrawalRequestService): azt az ÁSZF nem zárhatja
 * ki, ezért a felfüggesztett user is elérheti.
 *
 * A Stripe-hívások hibája SOSEM akadályozza meg a felfüggesztést/döntést: naplózzuk (report()).
 */
class SuspensionBillingService
{
    public function pauseBilling(User $user): void
    {
        foreach ($this->validSubscriptions($user) as $subscription) {
            try {
                Cashier::stripe()->subscriptions->update($subscription->stripe_id, ['pause_collection' => ['behavior' => 'void']]);
            } catch (ApiErrorException $e) {
                report($e);
            }
        }
    }

    public function resumeBilling(User $user): void
    {
        foreach ($this->validSubscriptions($user) as $subscription) {
            try {
                // Az üres string a Stripe API-ban törli a pause_collection értékét.
                Cashier::stripe()->subscriptions->update($subscription->stripe_id, ['pause_collection' => '']);
            } catch (ApiErrorException $e) {
                report($e);
            }
        }
    }

    /**
     * Az összes érvényes előfizetés azonnali lemondása, visszatérítés/jóváírás nélkül.
     *
     * @return int a lemondott előfizetések száma
     */
    public function cancelSubscriptions(User $user): int
    {
        $cancelled = 0;

        foreach ($this->validSubscriptions($user) as $subscription) {
            try {
                $subscription->noProrate()->cancelNow();
                $cancelled++;
            } catch (ApiErrorException $e) {
                report($e);
            }
        }

        return $cancelled;
    }

    public function hasActiveSubscription(User $user): bool
    {
        return $this->validSubscriptions($user) !== [];
    }

    /**
     * A határidőnél régebben felfüggesztett, fellebbezés nélküli (vagy már elbírált)
     * userek előfizetésének lemondása. Függő fellebbezésnél nem mondunk le (előbb döntés kell).
     *
     * @return int a lemondott előfizetések száma
     */
    public function cancelLongSuspended(): int
    {
        $days = (int) config('moderation.suspension_cancel_after_days');
        $cancelled = 0;

        User::whereNotNull('suspended_at')
            ->where('suspended_at', '<=', now()->subDays($days))
            ->whereDoesntHave('appeals', fn ($appeals) => $appeals->where('status', AppealStatus::Pending->value))
            ->whereHas('subscriptions')
            ->each(function (User $user) use (&$cancelled): void {
                $cancelled += $this->cancelSubscriptions($user);
            });

        return $cancelled;
    }

    /**
     * @return list<Subscription>
     */
    private function validSubscriptions(User $user): array
    {
        return $user->subscriptions()->get()->filter(fn (Subscription $subscription) => $subscription->valid())->values()->all();
    }
}
