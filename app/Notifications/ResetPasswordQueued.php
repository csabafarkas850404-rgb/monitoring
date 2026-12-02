<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Crypt;

/**
 * Jelszó-visszaállító levél a saját "mail" queue-n - lásd App\Support\Queues::MAIL.
 */
class ResetPasswordQueued extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function toMail($notifiable): MailMessage
    {
        // Lásd VerifyEmailQueued docblockja - a locale-t a User::preferredLocale()
        // alapján a notification-küldés automatikusan állítja be.
        //
        // Az email címet szándékosan NEM tesszük bele nyíltan az URL-be (query
        // stringbe) - az csak szerver/proxy logokban és a Referer headerben
        // szivárogna. Helyette az APP_KEY-jel titkosított változata utazik
        // (encrypted_email), amiből a ResetPasswordController::showResetForm()
        // előre kitölti a form email mezőjét.
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'encrypted_email' => Crypt::encryptString($notifiable->getEmailForPasswordReset()),
        ], false));

        return (new MailMessage)
            ->subject(__('mail-notifications.reset_password.subject'))
            ->markdown('emails.reset-password', [
                'url' => $resetUrl,
                'user' => $notifiable,
            ]);
    }
}
