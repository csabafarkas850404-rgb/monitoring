<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Egyszer használatos belépési link - lásd App\Services\LoginLinkService.
 * A saját "mail" queue-n megy (lásd App\Support\Queues::MAIL): a user a
 * belépési oldalon várja, ezért nem állhat a default sor tömegjobjai mögé,
 * de a webkérésben sem futhat - korábban egy SES-fojtás vagy -lassulás a
 * belépési kérést akasztotta meg, illetve hibára futtatta.
 */
class LoginLinkNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(
        public string $url,
        public int $ttlMinutes,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('auth.login_link.email.subject'))
            ->greeting(__('auth.login_link.email.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.login_link.email.intro'))
            ->action(__('auth.login_link.email.action'), $this->url)
            ->line(__('auth.login_link.email.expires', ['minutes' => $this->ttlMinutes]));

        if (! $notifiable->hasVerifiedEmail()) {
            $message->line(__('auth.login_link.email.activates'));
        }

        return $message->line(__('auth.login_link.email.outro'));
    }
}
