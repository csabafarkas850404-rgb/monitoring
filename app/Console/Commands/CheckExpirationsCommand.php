<?php

namespace App\Console\Commands;

use App\Mail\ExpirationReminder;
use App\Services\ExpirationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Naponta: frissíti az admin "Lejáratok" oldal automatikus tételeit (TLS-
 * tanúsítványok), majd a config('expirations.notify_days_before') szerint
 * esedékes emlékeztetőkről EGY összesítő emailt küld (App\Mail\
 * ExpirationReminder) a MAIL_ERROR_ADDRESSES címzetteknek. Egy tétel minden
 * napszámnál csak egyszer szerepel - a lejárati dátum módosításakor az
 * emlékeztetők újraindulnak (lásd App\Models\Expiration::booted()).
 */
class CheckExpirationsCommand extends Command
{
    protected $signature = 'expirations:check';

    protected $description = 'Frissíti az automatikus lejárati tételeket, és emailben emlékeztet a közelgő lejáratokra.';

    public function handle(ExpirationService $expirations): int
    {
        foreach ($expirations->refreshTlsCertificates() as $unreachableHost) {
            $this->warn("A(z) {$unreachableHost} TLS-tanúsítványa nem olvasható ki - a tétele nem frissült.");
        }

        $reminders = $expirations->dueReminders();

        if ($reminders->isEmpty()) {
            $this->info('Nincs esedékes lejárati emlékeztető.');

            return self::SUCCESS;
        }

        $recipients = config('mail.error_addresses', []);

        if ($recipients === []) {
            $this->warn("{$reminders->count()} esedékes lejárati emlékeztető, de nincs beállítva MAIL_ERROR_ADDRESSES - nem küldtem emailt.");

            return self::SUCCESS;
        }

        Mail::to($recipients)->send(new ExpirationReminder($reminders->map(fn (array $reminder): array => [
            'name' => $reminder['expiration']->name,
            'category' => $reminder['expiration']->category->value,
            'expires_on' => $reminder['expiration']->expires_on->toDateString(),
            'days_left' => $reminder['expiration']->daysLeft(),
        ])->all()));

        foreach ($reminders as $reminder) {
            foreach ($reminder['days_before'] as $daysBefore) {
                $reminder['expiration']->markNotifiedAt($daysBefore);
            }
        }

        $this->info("Lejárati emlékeztető elküldve ({$reminders->count()} tétel): ".implode(', ', $recipients));

        return self::SUCCESS;
    }
}
