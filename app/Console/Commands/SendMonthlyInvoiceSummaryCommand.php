<?php

namespace App\Console\Commands;

use App\Services\InvoiceSummaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Havonta egyszer (az előző hónapra vonatkozóan) egy ÖSSZESÍTETT
 * számla-riportot küld a könyvelőnek (darabszám, bruttó/nettó forgalom,
 * ÁFA, sztornók), NEM az egyes számlák egyenkénti forwardolását - lásd
 * App\Services\InvoiceSummaryService docblockja (ugyanez a logika szolgálja
 * ki a napi/heti változatot is).
 *
 * ACCOUNTANT_ADDRESSES nélkül csendben no-op (lásd config/mail.php
 * accountant_addresses - SZÁNDÉKOSAN külön lista a MAIL_ERROR_ADDRESSES-től).
 */
class SendMonthlyInvoiceSummaryCommand extends Command
{
    protected $signature = 'invoices:monthly-summary';

    protected $description = 'Havi számla-összesítő (darabszám, forgalom, ÁFA) elküldése a könyvelőnek az előző hónapra.';

    public function handle(InvoiceSummaryService $summaryService): int
    {
        // Az előző hónap a számlázási (budapesti) időzóna szerint; az UTC-re
        // váltást az InvoiceSummaryService végzi.
        $periodStart = Carbon::now(config('invoicing.timezone'))->subMonthNoOverflow()->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $periodLabel = $periodStart->locale(app()->getLocale())->translatedFormat('Y. F');

        if (! $summaryService->send(__('mail-notifications.invoice_summary.frequency_monthly'), $periodStart, $periodEnd, $periodLabel)) {
            $this->comment('ACCOUNTANT_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        $this->info("Havi összesítő elküldve ({$periodLabel}).");

        return self::SUCCESS;
    }
}
