<?php

namespace App\Http\Requests;

use App\Enums\EventInvitePlan;

/**
 * Az esemény-meghívás csomagok checkoutja
 * (PaymentController::checkoutEventInviteSubscription()). Alapból kikapcsolt
 * (404), lásd config/services.php stripe.event_invites_enabled.
 */
class CheckoutEventInviteSubscriptionRequest extends CheckoutPlanRequest
{
    public function authorize(): bool
    {
        abort_unless(config('services.stripe.event_invites_enabled'), 404);

        return true;
    }

    public function planClass(): string
    {
        return EventInvitePlan::class;
    }

    public function intentType(): string
    {
        return 'event_invite_subscription';
    }
}
