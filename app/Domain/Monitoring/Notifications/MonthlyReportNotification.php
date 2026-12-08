<?php

namespace App\Domain\Monitoring\Notifications;

use App\Models\User;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A havi riport összefoglalója e-mailben (ügynökségi csomagok): egy levél csoportonként (és egy a
 * csoport nélküli monitorokról), a részletes, nyomtatható riport linkjével.
 */
class MonthlyReportNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue;

    /**
     * @param  list<string>  $lines  monitoronkénti összefoglaló sorok
     */
    public function __construct(
        public readonly string $monthLabel,
        public readonly ?string $groupName,
        public readonly array $lines,
        public readonly string $url,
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
        $scope = $this->groupName ?? __('monitoring.reports.ungrouped');

        return (new MailMessage)
            ->subject(__('monitoring.reports.mail_subject', ['month' => $this->monthLabel, 'group' => $scope]))
            ->markdown('monitoring.emails.alert', [
                'heading' => __('monitoring.reports.heading', ['month' => $this->monthLabel]),
                'greeting' => $notifiable instanceof User ? __('monitoring.alerts.greeting', ['name' => $notifiable->name]) : __('monitoring.alerts.greeting_generic'),
                'intro' => __('monitoring.reports.mail_intro', ['group' => $scope]),
                'lines' => $this->lines,
                'outro' => __('monitoring.reports.note'),
                'action' => __('monitoring.reports.mail_action'),
                'url' => $this->url,
            ]);
    }
}
