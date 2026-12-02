<?php

namespace App\Notifications;

use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A szolgáltatás azonnali megkezdésére vonatkozó kérés visszaigazolása a felhasználónak, tartós
 * adathordozón (e-mailben): a fizetéskor kipipált nyilatkozat szövegével, az időponttal és az
 * elállási joggal (2011/83/EU 8. cikk (7)-(8), 14. cikk (3)). Csak a jogszabályi elállási joggal
 * rendelkezőnek megy - lásd WithdrawalRefundService::sendImmediatePerformanceConfirmation().
 * A locale-t a User::preferredLocale() alapján a notification-küldés automatikusan állítja be.
 */
class ImmediatePerformanceConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $planLabel,
        public readonly CarbonInterface $acknowledgedAt,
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
        $days = EuWithdrawalRefundPolicy::WITHDRAWAL_WINDOW_DAYS;
        $timezone = config('app.timezone');

        return (new MailMessage)
            ->subject(__('mail-notifications.immediate_performance_confirmation.subject'))
            ->markdown('emails.immediate-performance-confirmation', [
                'user' => $notifiable,
                'plan' => $this->planLabel,
                'acknowledgedAt' => $this->acknowledgedAt->timezone($timezone)->format('Y.m.d. H:i'),
                'statement' => __('payment.checkout.consent_checkbox', ['days' => $days]),
                'days' => $days,
                'deadline' => $this->acknowledgedAt->timezone($timezone)->addDays($days)->format('Y.m.d.'),
                'subscriptionUrl' => route('subscription.index'),
            ]);
    }
}
