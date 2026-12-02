<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Biztonsági értesítés a fiók RÉGI e-mail-címére, miután az e-mail-csere
 * megerősítése megtörtént (lásd App\Http\Controllers\AccountController::
 * confirmEmail()). Ha nem a fiók tulajdonosa cserélte le a címet (pl. egy
 * ellopott sessionnel), csak így szerezhet róla tudomást - a fiók többi
 * levele már az új címre megy. Korábban erről nem ment értesítés.
 *
 * Mint ConfirmEmailChangeNotification: AnonymousNotifiable-nek megy
 * (Notification::route('mail', $oldEmail)), a locale-t a hívó állítja be. Az
 * új címet csak részben (maszkolva) mutatja.
 */
class EmailChangedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(
        public string $name,
        public string $maskedNewEmail,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail-notifications.email_changed.subject'))
            ->markdown('emails.email-changed', [
                'name' => $this->name,
                'maskedNewEmail' => $this->maskedNewEmail,
                'supportUrl' => route('support.report.index'),
            ]);
    }

    /**
     * Az új cím maszkolt alakja (pl. "k***@example.com") - a régi cím
     * tulajdonosa felismeri, ha a sajátja, de egy idegen nem tudja meg belőle
     * a teljes címet.
     */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
