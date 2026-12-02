<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Az új email-címre küldött megerősítő levél email-csere kérésekor - lásd
 * App\Http\Controllers\AccountController::updateEmail(). A notifiable itt
 * nem a User model (Notification::route('mail', $newEmail)->notify(...)
 * útján megy ki, mert a User Notifiable trait-je alapértelmezetten a
 * $user->email-re routolna, ami még a RÉGI cím) - egy AnonymousNotifiable
 * pedig nem implementálhatja a HasLocalePreference-t, ezért a hívó oldalon
 * (AccountController::updateEmail()) a fluent Notification::locale()
 * metódussal kell beállítani a locale-t, nem itt.
 *
 * A saját "mail" queue-n megy (lásd App\Support\Queues::MAIL): a user a
 * megerősítő levelet várja.
 */
class ConfirmEmailChangeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(
        public string $confirmationUrl,
        public string $name,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail-notifications.confirm_email_change.subject'))
            ->markdown('emails.confirm-email-change', [
                'url' => $this->confirmationUrl,
                'name' => $this->name,
            ]);
    }
}
