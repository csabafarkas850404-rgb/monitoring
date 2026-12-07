<?php

namespace App\Domain\Monitoring\Notifications;

use App\Domain\Monitoring\Models\AlertChannel;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Tesztüzenet egy megerősített e-mail csatornára, hogy a felhasználó
 * ellenőrizhesse, megérkeznek-e az értesítések.
 */
class AlertChannelTestNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue, SerializesModels;

    public function __construct(public readonly AlertChannel $channel) {}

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
            ->subject(__('monitoring.channels.test.subject'))
            ->markdown('monitoring.emails.alert', [
                'heading' => __('monitoring.channels.test.heading'),
                'greeting' => __('monitoring.alerts.greeting_generic'),
                'intro' => __('monitoring.channels.test.intro', ['channel' => $this->channel->name]),
                'lines' => [],
                'outro' => null,
                'action' => __('monitoring.channels.test.action'),
                'url' => route('monitors.index'),
            ]);
    }
}
