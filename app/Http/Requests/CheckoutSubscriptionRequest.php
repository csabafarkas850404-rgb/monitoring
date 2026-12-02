<?php

namespace App\Http\Requests;

use App\Enums\SubscriptionPlan;

/**
 * A match-keret csomagok checkoutja (PaymentController::checkoutSubscription()).
 */
class CheckoutSubscriptionRequest extends CheckoutPlanRequest
{
    public function planClass(): string
    {
        return SubscriptionPlan::class;
    }

    public function intentType(): string
    {
        return 'subscription';
    }
}
