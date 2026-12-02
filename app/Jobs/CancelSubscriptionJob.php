<?php

namespace App\Jobs;

use App\Models\Subscription;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Stripe\Subscription as StripeSubscription;
use Throwable;

/**
 * Egy előfizetés azonnali, jóváírás nélküli lemondása a háttérben,
 * újrapróbálással - ha a szinkron lemondás egy visszatérítés után elhasalt
 * (App\Services\VoluntaryRefundService, WithdrawalRequestService). Korábban
 * ilyenkor a pénz visszament, de az előfizetés tovább futott, és a következő
 * hónapban újra terhelte a usert.
 *
 * Jóváírás nélkül (noProrate()): a fel nem használt időt a visszatérítés már
 * kifizette - egy időarányos Stripe-jóváírás a következő számlából még egyszer
 * levonná.
 */
class CancelSubscriptionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    public function __construct(
        public readonly int $subscriptionId,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    public function handle(): void
    {
        $subscription = Subscription::find($this->subscriptionId);

        // Közben lemondták (pl. a webhook, egy admin, vagy egy korábbi futás).
        if ($subscription === null || $subscription->ended() || $subscription->stripe_status === StripeSubscription::STATUS_CANCELED) {
            return;
        }

        $subscription->noProrate()->cancelNow();
    }

    /**
     * Minden próbálkozás elhasalt: a pénz már visszament, az előfizetést kézzel
     * kell lemondani a Stripe-ban, különben újra terhel - a hibajelentőn át az
     * adminnak jelezzük.
     */
    public function failed(Throwable $e): void
    {
        report(new RuntimeException(
            "A(z) #{$this->subscriptionId} előfizetés lemondása visszatérítés után véglegesen elhasalt - kézzel kell lemondani a Stripe-ban, különben a következő időszakban újra terhel.",
            previous: $e,
        ));
    }
}
