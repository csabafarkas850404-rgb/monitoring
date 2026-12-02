<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Lejárati emlékeztető az admin "Lejáratok" oldal tételeiről (lásd
 * App\Console\Commands\CheckExpirationsCommand) - üzemeltetési email, nem
 * egy konkrét User-nek szól, ezért sima Mailable, ugyanaz a minta, mint
 * App\Mail\AiTokenUsageAlert.
 */
class ExpirationReminder extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{name: string, category: string, expires_on: string, days_left: int}>  $items
     */
    public function __construct(public readonly array $items) {}

    public function build(): self
    {
        return $this
            ->subject(__('mail-notifications.expiration_reminder.subject', ['app' => config('app.name'), 'count' => count($this->items)]))
            ->markdown('emails.expiration-reminder', ['items' => $this->items]);
    }
}
