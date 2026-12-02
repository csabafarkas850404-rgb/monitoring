<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Laravel\Cashier\Payment;

/**
 * A Cashier saját WebhookController::handleInvoicePaymentActionRequired()-ja
 * hívja (invoice.payment_action_required - pl. 3D Secure/SCA megerősítést
 * igénylő fizetés), ha a `cashier.payment_notification` konfig ki van
 * töltve (lásd .env CASHIER_PAYMENT_NOTIFICATION) - erre a konstruktor-
 * szerződésre (egyetlen Laravel\Cashier\Payment paraméter) van szüksége.
 */
class PaymentActionRequiredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Payment $payment,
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
            ->subject(__('mail-notifications.payment_action_required.subject'))
            ->markdown('emails.payment-action-required', [
                'user' => $notifiable,
                'amount' => $this->payment->amount(),
                'url' => route('cashier.payment', $this->payment->id),
            ]);
    }
}
