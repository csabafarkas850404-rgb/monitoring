<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Az email-aktiváló levél - az aktiválás kötelező, a user addig nem tudja
 * használni az oldalt, ezért a saját "mail" queue-n megy (lásd
 * App\Support\Queues::MAIL), nem a default sor tömegjobjai mögött.
 */
class VerifyEmailQueued extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(public string $verificationUrl) {}

    public function toMail($notifiable): MailMessage
    {
        // A locale-t a User::preferredLocale() (HasLocalePreference) alapján
        // a Laravel notification-küldés automatikusan, biztonságosan
        // (visszaállítva) állítja be - lásd a User modell docblockját.
        return (new MailMessage)
            ->subject(__('mail-notifications.verify_email.subject'))
            ->markdown('emails.verify-email', [
                'url' => $this->verificationUrl,
                'user' => $notifiable,
            ]);
    }
}
