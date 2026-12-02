<?php

namespace App\Console\Commands;

use App\Services\InvoiceSummaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Naponta egyszer (az előző (tegnapi) napra vonatkozóan) egy ÖSSZESÍTETT
 * számla-riportot küld a könyvelőnek - lásd App\Services\InvoiceSummaryService
 * docblockja (ugyanez a logika szolgálja ki a heti/havi változatot is).
 *
 * ACCOUNTANT_ADDRESSES nélkül csendben no-op (lásd config/mail.php
 * accountant_addresses).
 */
class SendDailyInvoiceSummaryCommand extends Command
{
    protected $signature = 'invoices:daily-summary';

    protected $description = 'Napi számla-összesítő (darabszám, forgalom, ÁFA) elküldése a könyvelőnek az előző napra.';

    public function handle(InvoiceSummaryService $summaryService): int
    {
        // A "tegnap" a számlázási (budapesti) időzóna szerinti nap; az UTC-re
        // váltást az InvoiceSummaryService végzi a lekérdezés előtt.
        $periodStart = Carbon::now(config('invoicing.timezone'))->subDay()->startOfDay();
        $periodEnd = $periodStart->copy()->endOfDay();
        $periodLabel = $periodStart->locale(app()->getLocale())->translatedFormat('Y. F j.');

        if (! $summaryService->send(__('mail-notifications.invoice_summary.frequency_daily'), $periodStart, $periodEnd, $periodLabel)) {
            $this->comment('ACCOUNTANT_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        $this->info("Napi összesítő elküldve ({$periodLabel}).");

        return self::SUCCESS;
    }
}
