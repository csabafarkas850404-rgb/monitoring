<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Mail\InvoiceSummary;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SendMonthlyInvoiceSummaryCommandTest extends TestCase
{
    use RefreshDatabase;

    private function billingAccount(): BillingAccount
    {
        return BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);
    }

    private function invoice(BillingAccount $account, InvoiceType $type, Carbon $issuedAt, int $subtotal, int $tax, int $total): Invoice
    {
        return Invoice::create([
            'billing_account_id' => $account->id,
            'idempotency_key' => (string) Str::uuid(),
            'type' => $type,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Issued,
            'currency' => 'huf',
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'issued_at' => $issuedAt,
        ]);
    }

    public function test_it_is_a_no_op_without_accountant_addresses(): void
    {
        config()->set('mail.accountant_addresses', []);
        Mail::fake();

        $this->artisan('invoices:monthly-summary')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_it_summarizes_last_months_invoices_and_credit_notes(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        Carbon::setTestNow('2026-06-15 12:00:00 UTC');

        $account = $this->billingAccount();
        $lastMonth = Carbon::now()->subMonthNoOverflow()->startOfMonth()->addDays(5);

        // Ez a hónap - NEM szabad benne lennie az összesítőben.
        $this->invoice($account, InvoiceType::Invoice, Carbon::now(), 10000, 2700, 12700);

        // Előző hónap: 2 számla + 1 sztornó (negatív előjellel, lásd migráció).
        $this->invoice($account, InvoiceType::Invoice, $lastMonth, 10000, 2700, 12700);
        $this->invoice($account, InvoiceType::Invoice, $lastMonth->copy()->addDay(), 20000, 5400, 25400);
        $this->invoice($account, InvoiceType::CreditNote, $lastMonth->copy()->addDays(2), -10000, -2700, -12700);

        $this->artisan('invoices:monthly-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, function (InvoiceSummary $mail) {
            return $mail->hasTo('konyvelo@example.com')
                && $mail->summary['frequency_label'] === __('mail-notifications.invoice_summary.frequency_monthly')
                && $mail->summary['invoice_count'] === 2
                && $mail->summary['credit_note_count'] === 1
                && $mail->summary['gross_revenue'] === 25400
                && $mail->summary['net_revenue'] === 20000
                && $mail->summary['vat_total'] === 5400
                && $mail->summary['currency'] === 'HUF';
        });
    }

    public function test_it_uses_the_budapest_month_across_the_dst_change(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        // Előző hónap Budapest-idő szerint: 2026 március (az átállás a hónap közben van).
        Carbon::setTestNow('2026-04-01 06:00:00 UTC');

        $account = $this->billingAccount();

        // 02-28 23:00 UTC = 03-01 00:00 CET: a hónap első pillanata, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-02-28 23:00:00 UTC'), 1000, 270, 1270);
        // 03-31 21:59 UTC = 03-31 23:59 CEST: a hónap utolsó perce, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-31 21:59:00 UTC'), 2000, 540, 2540);
        // 02-28 22:59 UTC = 02-28 23:59 CET: február, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-02-28 22:59:00 UTC'), 5000, 1350, 6350);
        // 03-31 22:00 UTC = 04-01 00:00 CEST: április, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-31 22:00:00 UTC'), 9000, 2430, 11430);

        $this->artisan('invoices:monthly-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, fn (InvoiceSummary $mail) => $mail->summary['invoice_count'] === 2
            && $mail->summary['net_revenue'] === 3000);
    }
}
