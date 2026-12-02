<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A felfüggesztett usernek küldött értesítés - lásd
 * App\Http\Controllers\Admin\AdminReportController::action() /
 * App\Services\UserSafetyService::suspend(). A jelentő kiléte SZÁNDÉKOSAN
 * nincs benne.
 */
class AccountSuspendedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $reason) {}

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
            ->subject(__('mail-notifications.account_suspended.subject'))
            ->markdown('emails.account-suspended', [
                'user' => $notifiable,
                'reason' => $this->reason,
                'appealUrl' => route('appeal.show'),
                'hasSubscription' => $notifiable->subscriptions()->get()->contains(fn ($subscription) => $subscription->valid()),
                'cancelAfterDays' => (int) config('moderation.suspension_cancel_after_days'),
            ]);
    }
}
