<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A fellebbezőnek küldött döntés-értesítés - lásd
 * App\Http\Controllers\Admin\AdminReportController::approveAppeal()/denyAppeal().
 */
class AppealDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  bool  $stillSuspended  jóváhagyott fellebbezés, de a fiókot időközben egy másik
     *                                bejelentés alapján függesztették fel (lásd
     *                                AdminReportController::approveAppeal()) - a hozzáférés NEM áll vissza.
     */
    public function __construct(
        public readonly bool $approved,
        public readonly ?string $adminResponse = null,
        public readonly bool $subscriptionCancelled = false,
        public readonly bool $stillSuspended = false,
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
        $key = $this->approved ? 'approved' : 'denied';

        return (new MailMessage)
            ->subject(__("mail-notifications.appeal_decision.subject_{$key}"))
            ->markdown('emails.appeal-decision', [
                'user' => $notifiable,
                'approved' => $this->approved,
                'adminResponse' => $this->adminResponse,
                'subscriptionCancelled' => $this->subscriptionCancelled,
                'stillSuspended' => $this->stillSuspended,
            ]);
    }
}
