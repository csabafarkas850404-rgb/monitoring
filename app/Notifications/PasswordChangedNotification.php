<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Biztonsági értesítés a fiók e-mail-címére a jelszó megváltozásáról
 * (jelszócsere, jelszó-visszaállítás), illetve egy jelszó nélküli fiók első
 * jelszavának beállításáról - lásd AccountController::updatePassword(),
 * ResetPasswordController::resetPassword(). Ha nem a tulajdonos tette (pl. egy
 * ellopott sessionnel állítottak be jelszót, amivel onnantól tartósan be
 * lehet lépni), csak így szerez róla tudomást. Korábban erről nem ment
 * értesítés.
 */
class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(
        public bool $firstPassword = false,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $key = $this->firstPassword ? 'password_set' : 'password_changed';

        return (new MailMessage)
            ->subject(__("mail-notifications.{$key}.subject"))
            ->markdown('emails.password-changed', [
                'key' => $key,
                'name' => $notifiable->name,
                'resetUrl' => route('password.request'),
            ]);
    }
}
