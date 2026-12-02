<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Mail\InvoiceSummary;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * A napi/heti/havi számla-összesítő (App\Console\Commands\SendDailyInvoiceSummaryCommand/
 * SendWeeklyInvoiceSummaryCommand/SendMonthlyInvoiceSummaryCommand) közös
 * logikája - a három gyakoriság között csak az időszak (és a hozzá tartozó
 * feliratok) különbözik, a lekérdezés/összegzés/email-küldés azonos, ezért
 * egy helyen él, nem három egymást ismétlő parancsban.
 */
class InvoiceSummaryService
{
    /**
     * @return bool true, ha ténylegesen elküldte (van beállított accountant_addresses címzett)
     */
    public function send(string $frequencyLabel, Carbon $periodStart, Carbon $periodEnd, string $periodLabel): bool
    {
        $recipients = config('mail.accountant_addresses', []);

        if ($recipients === []) {
            return false;
        }

        // A hívó számlázási (budapesti) időzónában adja az időszakot; a
        // lekérdezés kötése a Carbon saját időzónája szerint formáz, ezért
        // az adatbázis (UTC) időzónájára kell váltani, különben az
        // időszakhatár elcsúszna (nyáron 2, télen 1 órával).
        $dbTimezone = (string) config('app.timezone');
        $periodStart = $periodStart->copy()->setTimezone($dbTimezone);
        $periodEnd = $periodEnd->copy()->setTimezone($dbTimezone);

        $invoices = Invoice::where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereBetween('issued_at', [$periodStart, $periodEnd])
            ->get();

        $creditNotes = Invoice::where('type', InvoiceType::CreditNote)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereBetween('issued_at', [$periodStart, $periodEnd])
            ->get();

        // A credit_note típusú sorok már ELŐJELESEN, negatív összeget
        // tárolnak (lásd 2026_08_20_090209_create_invoices_table.php
        // docblockja) - ezért ÖSSZEADNI kell őket az invoice sorokkal, nem
        // kivonni.
        $summary = [
            'frequency_label' => $frequencyLabel,
            'period_label' => $periodLabel,
            'invoice_count' => $invoices->count(),
            'credit_note_count' => $creditNotes->count(),
            'gross_revenue' => $invoices->sum('total') + $creditNotes->sum('total'),
            'net_revenue' => $invoices->sum('subtotal') + $creditNotes->sum('subtotal'),
            'vat_total' => $invoices->sum('tax') + $creditNotes->sum('tax'),
            'currency' => strtoupper((string) ($invoices->first()->currency ?? config('cashier.currency', 'huf'))),
        ];

        Mail::to($recipients)->send(new InvoiceSummary($summary));

        return true;
    }
}
