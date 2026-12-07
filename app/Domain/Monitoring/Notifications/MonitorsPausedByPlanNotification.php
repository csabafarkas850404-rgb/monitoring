<?php

namespace App\Domain\Monitoring\Notifications;

use App\Models\User;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Értesítés arról, hogy a csomag korlátja (csomaglefokozás vagy lejárt előfizetés) miatt
 * monitorok szüneteltetve lettek. Az adatokat nem töröljük, csomagváltással a monitorok
 * automatikusan újraindulnak.
 */
class MonitorsPausedByPlanNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue;

    public function __construct(
        public readonly int $pausedCount,
        public readonly int $limit,
        public readonly string $planLabel,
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
        return (new MailMessage)
            ->subject(__('monitoring.plan.paused_subject'))
            ->markdown('monitoring.emails.alert', [
                'heading' => __('monitoring.plan.paused_heading'),
                'greeting' => $notifiable instanceof User ? __('monitoring.alerts.greeting', ['name' => $notifiable->name]) : __('monitoring.alerts.greeting_generic'),
                'intro' => __('monitoring.plan.paused_intro', ['plan' => $this->planLabel, 'limit' => $this->limit, 'count' => $this->pausedCount]),
                'lines' => [],
                'outro' => __('monitoring.plan.paused_outro'),
                'action' => __('monitoring.plan.paused_action'),
                'url' => route('payment.choose'),
            ]);
    }
}
