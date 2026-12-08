<?php

namespace App\Domain\Monitoring\Notifications;

use App\Models\User;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Az üzemeltetőknek (superadminoknak): a monitoring saját életjele hibát jelez (scheduler, worker, a
 * queue késése vagy az esedékes ellenőrzések), illetve helyreállt.
 */
class SelfMonitoringAlertNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue;

    /**
     * @param  list<string>  $problems  a SelfMonitor::status() problems kulcsai (üres: helyreállt)
     * @param  array<string, int|null>  $details
     */
    public function __construct(public readonly array $problems, public readonly array $details = []) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $recovered = $this->problems === [];
        $lines = array_map(fn (string $problem): string => __('monitoring.self.problems.'.$problem, [
            'seconds' => $this->details['queue_lag'] ?? 0,
            'count' => $this->details['overdue_monitors'] ?? 0,
        ]), $this->problems);

        return (new MailMessage)
            ->subject($recovered ? __('monitoring.self.recovered_subject') : __('monitoring.self.alert_subject'))
            ->markdown('monitoring.emails.alert', [
                'heading' => $recovered ? __('monitoring.self.recovered_subject') : __('monitoring.self.alert_subject'),
                'greeting' => $notifiable instanceof User ? __('monitoring.alerts.greeting', ['name' => $notifiable->name]) : __('monitoring.alerts.greeting_generic'),
                'intro' => $recovered ? __('monitoring.self.recovered_intro') : __('monitoring.self.alert_intro'),
                'lines' => $lines,
                'outro' => null,
                'action' => __('monitoring.self.action'),
                'url' => route('monitors.index'),
            ]);
    }
}
