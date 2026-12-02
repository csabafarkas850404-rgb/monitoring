<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Napi/heti/havi számla-összesítő a könyvelőnek (lásd App\Services\
 * InvoiceSummaryService és a három App\Console\Commands\Send*InvoiceSummaryCommand
 * parancs) - egyetlen összesítő szám-csomag (darabszám, forgalom,
 * ÁFA-bontás), NEM az egyes számlák egyenkénti forwardolása. A tényleges
 * tételes exportot/NAV-adatszolgáltatást a Billingo saját felülete adja, ide
 * csak egy link mutat rá.
 */
class InvoiceSummary extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{frequency_label: string, period_label: string, invoice_count: int, credit_note_count: int, gross_revenue: float, net_revenue: float, vat_total: float, currency: string}  $summary
     */
    public function __construct(public readonly array $summary) {}

    public function build(): self
    {
        return $this
            ->subject(__('mail-notifications.invoice_summary.subject', ['app' => config('app.name'), 'frequency' => $this->summary['frequency_label'], 'period' => $this->summary['period_label']]))
            ->markdown('emails.invoice-summary', ['summary' => $this->summary]);
    }
}
