<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Az admin belépés második lépésének egyszer használatos kódja - lásd
 * App\Services\MfaService::sendEmailCode(). A saját "mail" queue-n megy,
 * ugyanazért, mint a LoginLinkNotification.
 */
class MfaEmailCodeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(
        public string $code,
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
        return (new MailMessage)
            ->subject(__('mfa.email.subject'))
            ->greeting(__('mfa.email.greeting', ['name' => $notifiable->name]))
            ->line(__('mfa.email.intro'))
            ->line('**'.$this->code.'**')
            ->line(__('mfa.email.expires', ['minutes' => $this->ttlMinutes]))
            ->line(__('mfa.email.outro'));
    }
}
