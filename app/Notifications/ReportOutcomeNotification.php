<?php

namespace App\Notifications;

use App\Enums\ReportStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A jelentőnek küldött visszajelzés a bejelentése elbírálásáról - lásd
 * App\Http\Controllers\Admin\AdminReportController::dismiss()/action(). A
 * konkrét intézkedés részleteit (pl. hogy felfüggesztés történt-e) SZÁNDÉKOSAN
 * nem tartalmazza, csak az általános eredményt - a jelentett user büntetése
 * nem a jelentő dolga.
 */
class ReportOutcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReportStatus $outcome) {}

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
            ->subject(__('mail-notifications.report_outcome.subject'))
            ->markdown('emails.report-outcome', [
                'user' => $notifiable,
                'dismissed' => $this->outcome === ReportStatus::Dismissed,
            ]);
    }
}
