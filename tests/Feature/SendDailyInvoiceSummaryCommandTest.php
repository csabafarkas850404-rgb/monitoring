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

class SendDailyInvoiceSummaryCommandTest extends TestCase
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

        $this->artisan('invoices:daily-summary')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_it_summarizes_yesterdays_invoices_and_credit_notes(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        Carbon::setTestNow('2026-06-15 12:00:00 UTC');

        $account = $this->billingAccount();
        $yesterday = Carbon::yesterday()->addHours(10);

        // Ma és tegnapelőtt - NEM szabad benne lenniük az összesítőben.
        $this->invoice($account, InvoiceType::Invoice, Carbon::now(), 10000, 2700, 12700);
        $this->invoice($account, InvoiceType::Invoice, Carbon::yesterday()->subDay()->addHours(10), 5000, 1350, 6350);

        // Tegnap: 2 számla + 1 sztornó (negatív előjellel, lásd migráció).
        $this->invoice($account, InvoiceType::Invoice, $yesterday, 10000, 2700, 12700);
        $this->invoice($account, InvoiceType::Invoice, $yesterday->copy()->addHour(), 20000, 5400, 25400);
        $this->invoice($account, InvoiceType::CreditNote, $yesterday->copy()->addHours(2), -10000, -2700, -12700);

        $this->artisan('invoices:daily-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, function (InvoiceSummary $mail) {
            return $mail->hasTo('konyvelo@example.com')
                && $mail->summary['frequency_label'] === __('mail-notifications.invoice_summary.frequency_daily')
                && $mail->summary['invoice_count'] === 2
                && $mail->summary['credit_note_count'] === 1
                && $mail->summary['gross_revenue'] === 25400
                && $mail->summary['net_revenue'] === 20000
                && $mail->summary['vat_total'] === 5400
                && $mail->summary['currency'] === 'HUF';
        });
    }

    public function test_it_uses_the_budapest_day_across_the_spring_dst_change(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        // 2026-03-29 a nyári időszámítás kezdete (23 órás nap), Budapest-idő szerint "tegnap" ez a nap.
        Carbon::setTestNow('2026-03-30 12:00:00 UTC');

        $account = $this->billingAccount();

        // 03-28 23:30 UTC = 03-29 00:30 CET: a nap első fél órája, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-28 23:30:00 UTC'), 1000, 270, 1270);
        // 03-28 22:30 UTC = 03-28 23:30 CET: még az előző nap, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-28 22:30:00 UTC'), 5000, 1350, 6350);
        // 03-29 21:59 UTC = 03-29 23:59 CEST: a nap utolsó perce, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-29 21:59:00 UTC'), 2000, 540, 2540);
        // 03-29 22:00 UTC = 03-30 00:00 CEST: már a következő nap, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-03-29 22:00:00 UTC'), 9000, 2430, 11430);

        $this->artisan('invoices:daily-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, fn (InvoiceSummary $mail) => $mail->summary['invoice_count'] === 2
            && $mail->summary['net_revenue'] === 3000);
    }

    public function test_it_uses_the_budapest_day_across_the_autumn_dst_change(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        // 2026-10-25 a nyári időszámítás vége (25 órás nap).
        Carbon::setTestNow('2026-10-26 12:00:00 UTC');

        $account = $this->billingAccount();

        // 10-24 22:00 UTC = 10-25 00:00 CEST: a nap első pillanata, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-10-24 22:00:00 UTC'), 1000, 270, 1270);
        // 10-25 22:59 UTC = 10-25 23:59 CET: a nap utolsó perce, benne van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-10-25 22:59:00 UTC'), 2000, 540, 2540);
        // 10-24 21:59 UTC = 10-24 23:59 CEST: előző nap, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-10-24 21:59:00 UTC'), 5000, 1350, 6350);
        // 10-25 23:00 UTC = 10-26 00:00 CET: következő nap, kint van.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-10-25 23:00:00 UTC'), 9000, 2430, 11430);

        $this->artisan('invoices:daily-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, fn (InvoiceSummary $mail) => $mail->summary['invoice_count'] === 2
            && $mail->summary['net_revenue'] === 3000);
    }

    public function test_an_invoice_issued_just_after_budapest_midnight_belongs_to_the_budapest_day(): void
    {
        config()->set('mail.accountant_addresses', ['konyvelo@example.com']);
        Mail::fake();
        Carbon::setTestNow('2026-07-16 06:30:00 UTC');

        $account = $this->billingAccount();

        // Nyáron 07-14 22:30 UTC = 07-15 00:30 Budapest: UTC szerint még 14-e, de a "tegnap" (15-e) számlája.
        $this->invoice($account, InvoiceType::Invoice, Carbon::parse('2026-07-14 22:30:00 UTC'), 1000, 270, 1270);

        $this->artisan('invoices:daily-summary')->assertSuccessful();

        Mail::assertQueued(InvoiceSummary::class, fn (InvoiceSummary $mail) => $mail->summary['invoice_count'] === 1);
    }
}
