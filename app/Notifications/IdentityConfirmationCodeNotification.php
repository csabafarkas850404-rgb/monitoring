<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A jelszó nélküli fiók újra-azonosító kódja - lásd
 * App\Services\IdentityConfirmationCodeService. A saját "mail" queue-n
 * megy, ugyanazért, mint a LoginLinkNotification.
 */
class IdentityConfirmationCodeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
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
            ->subject(__('auth.confirm_code.email.subject'))
            ->greeting(__('auth.confirm_code.email.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.confirm_code.email.intro'))
            ->line('**'.$this->code.'**')
            ->line(__('auth.confirm_code.email.expires', ['minutes' => $this->ttlMinutes]))
            ->line(__('auth.confirm_code.email.outro'));
    }
}
