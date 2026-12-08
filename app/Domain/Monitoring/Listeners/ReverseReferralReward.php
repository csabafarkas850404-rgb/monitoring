<?php

namespace App\Domain\Monitoring\Listeners;

use App\Domain\Monitoring\Services\ReferralService;
use App\Models\User;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * A Stripe charge.refunded webhookjára (a Cashier eseményén át, a base kontrollerét nem módosítva): ha a
 * meghívott fizetése teljesen visszatérítésre került, az ajánlói jutalma érvényét veszti. Részleges
 * visszatérítés nem számít.
 */
class ReverseReferralReward
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function handle(WebhookReceived $event): void
    {
        if (($event->payload['type'] ?? null) !== 'charge.refunded') {
            return;
        }

        $charge = $event->payload['data']['object'] ?? [];
        $customer = $charge['customer'] ?? null;
        $amount = (int) ($charge['amount'] ?? 0);
        $fullyRefunded = ($charge['refunded'] ?? false) === true || ($amount > 0 && (int) ($charge['amount_refunded'] ?? 0) >= $amount);

        if (! $fullyRefunded || ! is_string($customer)) {
            return;
        }

        $user = User::query()->where('stripe_id', $customer)->first();

        if ($user !== null) {
            $this->referrals->reverse($user);
        }
    }
}
