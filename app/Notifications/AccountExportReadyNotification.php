<?php

namespace App\Notifications;

use App\Models\AccountExport;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Értesítés, hogy az adatexport (GDPR 15., 20. cikk) letölthető - lásd
 * App\Jobs\GenerateAccountExportJob. Csak e-mail, a "mail" queue-n. A link a
 * bejelentkezést kérő webes letöltő útvonalra mutat (nincs benne titok: a
 * vendég előbb belép, majd visszakerül a letöltéshez). A locale-t a
 * User::preferredLocale() alapján a notification-küldés automatikusan állítja be.
 */
class AccountExportReadyNotification extends Notification implements ShouldQueue
{
    use SendsOnMailQueue;

    public function __construct(public readonly AccountExport $export) {}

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
            ->subject(__('mail-notifications.account_export_ready.subject'))
            ->markdown('emails.account-export-ready', [
                'user' => $notifiable,
                'downloadUrl' => route('account.export.download'),
                'expiresAt' => $this->export->expires_at->timezone(config('app.timezone'))->format('Y.m.d. H:i'),
            ]);
    }
}
