<?php

namespace App\Notifications;

use App\Services\LocalizedPriceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dunning email - sikertelen előfizetés-megújítás (invoice.payment_failed)
 * után küldjük, hogy a user tudjon reagálni (kártyacsere), mielőtt a Stripe
 * elfogyna a smart retry próbálkozásokból - lásd
 * StripeWebhookController::handleInvoicePaymentFailed().
 */
class PaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $amountDue,
        public readonly string $currency,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        // Lásd App\Notifications\VerifyEmailQueued docblockja - a locale-t a
        // User::preferredLocale() alapján a notification-küldés automatikusan
        // állítja be.
        return (new MailMessage)
            ->subject(__('mail-notifications.payment_failed.subject'))
            ->markdown('emails.payment-failed', [
                'user' => $notifiable,
                'amount' => $this->formattedAmount(),
                'portalUrl' => route('subscription.portal'),
            ]);
    }

    private function formattedAmount(): string
    {
        // Nem number_format()-tal kézzel (az mindig nullás tizedeshelyet és
        // magyar ezres-tagolást feltételezett, függetlenül a Stripe-tól
        // ténylegesen kapott pénznemtől) - lásd LocalizedPriceService::
        // formatAmount() docblockja a pénznemenkénti szabályokról.
        return app(LocalizedPriceService::class)->formatAmount($this->amountDue, $this->currency);
    }
}
