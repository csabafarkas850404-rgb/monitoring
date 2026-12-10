<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A VIES az időszakos újraellenőrzéskor (billing:reverify-vat) érvénytelennek jelezte a céges vevő korábban
 * megerősített EU-s közösségi adószámát: a fordított adózás megszűnt, a következő számlák ÁFÁ-val készülnek,
 * amíg a vevő érvényes adószámot nem ad meg.
 */
class VatNumberRevokedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $taxNumber) {}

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
            ->subject(__('billing.vat_revoked.subject'))
            ->line(__('billing.vat_revoked.intro', ['number' => $this->taxNumber]))
            ->line(__('billing.vat_revoked.consequence'))
            ->action(__('billing.vat_revoked.action'), route('billing.edit'));
    }
}
