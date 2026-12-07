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
 * Megerősítő levél egy új e-mail riasztási csatorna címére (névtelen
 * címzettnek: a cím még nem tartozik felhasználóhoz). A link aláírt és
 * 3 napig érvényes; csak a csatorna tulajdonosa tudja belépve megerősíteni.
 */
class AlertChannelVerificationNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue, SerializesModels;

    public function __construct(public readonly AlertChannel $channel, public readonly string $url) {}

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
            ->subject(__('monitoring.channels.verify.subject'))
            ->markdown('monitoring.emails.alert', [
                'heading' => __('monitoring.channels.verify.heading'),
                'greeting' => __('monitoring.alerts.greeting_generic'),
                'intro' => __('monitoring.channels.verify.intro', ['app' => config('app.name'), 'channel' => $this->channel->name]),
                'lines' => [],
                'outro' => __('monitoring.channels.verify.outro'),
                'action' => __('monitoring.channels.verify.action'),
                'url' => $this->url,
            ]);
    }
}
