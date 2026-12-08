<?php

namespace App\Domain\Monitoring\Listeners;

use App\Domain\Monitoring\Services\ReferralService;
use App\Models\User;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * A Stripe invoice.payment_succeeded webhookjára (a base kontrollere után, a Cashier eseményén át): ha a
 * kifizetett számla ajánlással regisztrált felhasználóé és pozitív összegű, rögzíti a meghívó jutalmát.
 * A base webhook-kontrollert így nem kell módosítani.
 */
class RewardReferral
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function handle(WebhookReceived $event): void
    {
        if (($event->payload['type'] ?? null) !== 'invoice.payment_succeeded') {
            return;
        }

        $invoice = $event->payload['data']['object'] ?? [];
        $amount = (int) ($invoice['amount_paid'] ?? 0);
        $customer = $invoice['customer'] ?? null;

        if ($amount <= 0 || ! is_string($customer)) {
            return;
        }

        $user = User::query()->where('stripe_id', $customer)->first();

        if ($user !== null) {
            $this->referrals->reward($user, $amount, (string) ($invoice['currency'] ?? 'huf'));
        }
    }
}
