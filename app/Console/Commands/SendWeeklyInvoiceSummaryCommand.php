<?php

namespace App\Console\Commands;

use App\Services\InvoiceSummaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Hetente egyszer (az előző (hétfőtől vasárnapig tartó) hétre vonatkozóan)
 * egy ÖSSZESÍTETT számla-riportot küld a könyvelőnek - lásd App\Services\
 * InvoiceSummaryService docblockja (ugyanez a logika szolgálja ki a
 * napi/havi változatot is).
 *
 * ACCOUNTANT_ADDRESSES nélkül csendben no-op (lásd config/mail.php
 * accountant_addresses).
 */
class SendWeeklyInvoiceSummaryCommand extends Command
{
    protected $signature = 'invoices:weekly-summary';

    protected $description = 'Heti számla-összesítő (darabszám, forgalom, ÁFA) elküldése a könyvelőnek az előző hétre.';

    public function handle(InvoiceSummaryService $summaryService): int
    {
        // Az előző ISO hét (hétfő-vasárnap) a számlázási (budapesti) időzóna
        // szerint; az UTC-re váltást az InvoiceSummaryService végzi.
        $periodStart = Carbon::now(config('invoicing.timezone'))->subWeek()->startOfWeek();
        $periodEnd = $periodStart->copy()->endOfWeek();
        $periodLabel = __('mail-notifications.invoice_summary.week_label', [
            'week' => $periodStart->isoWeek,
            'from' => $periodStart->copy()->locale(app()->getLocale())->translatedFormat('Y.m.d.'),
            'to' => $periodEnd->copy()->locale(app()->getLocale())->translatedFormat('Y.m.d.'),
        ]);

        if (! $summaryService->send(__('mail-notifications.invoice_summary.frequency_weekly'), $periodStart, $periodEnd, $periodLabel)) {
            $this->comment('ACCOUNTANT_ADDRESSES nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        $this->info("Heti összesítő elküldve ({$periodLabel}).");

        return self::SUCCESS;
    }
}
