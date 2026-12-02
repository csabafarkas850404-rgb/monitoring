<?php

namespace App\Notifications;

use App\Enums\WithdrawalRequestStatus;
use App\Models\WithdrawalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Az elállási nyilatkozat visszaigazolása a felhasználónak (tartós adathordozón,
 * e-mailben) - lásd App\Services\WithdrawalRequestService. A locale-t a
 * User::preferredLocale() alapján a notification-küldés automatikusan állítja be.
 */
class WithdrawalReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WithdrawalRequest $withdrawalRequest) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail-notifications.withdrawal_received.subject'))
            ->markdown('emails.withdrawal-received', [
                'user' => $notifiable,
                'plan' => $this->withdrawalRequest->plan_label,
                'refunded' => $this->withdrawalRequest->status === WithdrawalRequestStatus::Refunded,
                'requestedAt' => $this->withdrawalRequest->requested_at->timezone(config('app.timezone'))->format('Y.m.d. H:i'),
                'contractStartedAt' => $this->withdrawalRequest->contract_started_at->timezone(config('app.timezone'))->format('Y.m.d.'),
            ]);
    }
}
