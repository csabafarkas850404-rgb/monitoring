<?php

namespace Tests\Feature;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Mail\InvoiceReconciliationAlert;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Stripe\Collection as StripeCollection;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * QUEUE_CONNECTION=sync a teszt-környezetben (lásd phpunit.xml) - az
 * InvoiceReconciliationService::autoFix() által dispatch-elt jobok emiatt
 * ITT, ténylegesen (nem fake-elve) lefutnak, mielőtt a parancs újra
 * megnézné, mi maradt. Ez lehetővé teszi, hogy valódi önjavítást (és annak
 * hiányát) teszteljünk, nem csak azt, hogy egy job dispatch-elődött.
 */
class ReconcileInvoicesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['invoicing.reconciliation.settle_wait_seconds' => 0]);
        config(['mail.error_addresses' => ['ops@example.test']]);

        // QUEUE_CONNECTION=sync miatt (lásd osztály docblock) a sikeresen
        // (újra)kiállított számla CreateInvoiceJob-ja itt ténylegesen
        // dispatch-eli (és lefuttatja) az ArchiveInvoicePdfJob-ot is - ennek
        // valódi S3-hívás nélkül kell lefutnia.
        Storage::fake('s3_invoices');
    }

    private function billingAccount(): BillingAccount
    {
        return BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
    }

    public function test_it_does_not_send_mail_when_there_is_nothing_to_reconcile(): void
    {
        Mail::fake();

        $this->artisan('invoices:reconcile')->assertSuccessful();

        Mail::assertNothingSent();
    }

    /**
     * A webhook egyáltalán nem érkezett meg: sem számla, sem fizetési napló
     * nincs, a pénz viszont beérkezett a Stripe-nál. Csak a Stripe-oldali
     * napi egyeztetés veszi észre, és emailben riaszt.
     */
    public function test_it_alerts_about_a_stripe_charge_whose_webhook_never_arrived(): void
    {
        Mail::fake();
        config(['invoicing.reconciliation.stripe_check_enabled' => true, 'cashier.secret' => 'sk_test_x']);

        $stripe = Mockery::mock(StripeClient::class);
        $stripe->charges = Mockery::mock();
        $stripe->charges->shouldReceive('all')->once()->andReturn(StripeCollection::constructFrom([
            'object' => 'list',
            'has_more' => false,
            'data' => [[
                'object' => 'charge', 'id' => 'ch_lost', 'payment_intent' => 'pi_lost_webhook', 'status' => 'succeeded', 'paid' => true,
                'amount' => 1990, 'currency' => 'huf', 'customer' => 'cus_lost', 'created' => now()->subDay()->getTimestamp(),
            ]],
        ]));
        $stripe->refunds = Mockery::mock();
        $stripe->refunds->shouldReceive('all')->once()->andReturn(StripeCollection::constructFrom(['object' => 'list', 'has_more' => false, 'data' => []]));
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $this->artisan('invoices:reconcile')->assertSuccessful();

        Mail::assertQueued(InvoiceReconciliationAlert::class, fn (InvoiceReconciliationAlert $mail): bool => $mail->reconcileResult['stripe_unrecorded_charges'][0]['payment_intent'] === 'pi_lost_webhook');
    }

    /**
     * A "failed" számla mögötti ok időközben megszűnt (a FakeInvoiceProvider
     * most sikeresen kiállítja) - az autoFix() újrapróbálkozása (sync queue
     * miatt itt azonnal lefut) magától rendbe teszi, admin-riasztás NÉLKÜL.
     */
    public function test_it_self_heals_a_failed_invoice_without_sending_mail(): void
    {
        Mail::fake();

        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);

        $invoice = Invoice::create([
            'billing_account_id' => $this->billingAccount()->id,
            'idempotency_key' => 'reconcile-cmd-1',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Failed,
            'failure_reason' => 'Korábbi, azóta megszűnt hiba.',
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 1000,
        ]);

        $this->artisan('invoices:reconcile')->assertSuccessful();

        // QUEUE_CONNECTION=sync miatt a CreateInvoiceJob sikere után rögtön
        // lefutó SendInvoiceJob is lefut - a számla "sent"-ig jut, nem csak
        // "issued"-ig.
        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status);
        $this->assertNull($invoice->fresh()->failure_reason);
        Mail::assertNothingSent();
    }

    /**
     * A "failed" számla mögötti ok TARTÓS (a provider továbbra is elutasítja) -
     * az autoFix() újrapróbálkozása nem old meg semmit, ezt már jeleznie
     * kell az adminnak.
     */
    public function test_it_alerts_when_a_failed_invoice_still_fails_after_auto_fix(): void
    {
        Mail::fake();

        $stillFailingProvider = new FakeInvoiceProvider;
        $stillFailingProvider->shouldFail = true;
        $this->app->instance(InvoiceProvider::class, $stillFailingProvider);

        Invoice::create([
            'billing_account_id' => $this->billingAccount()->id,
            'idempotency_key' => 'reconcile-cmd-2',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Failed,
            'failure_reason' => 'Tartósan hibás adat.',
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 1000,
        ]);

        $this->artisan('invoices:reconcile')->assertSuccessful();

        Mail::assertQueued(
            InvoiceReconciliationAlert::class,
            fn (InvoiceReconciliationAlert $mail) => $mail->reconcileResult['failed_invoices']->count() === 1,
        );
    }

    public function test_it_does_not_send_mail_when_no_recipients_are_configured(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => []]);

        $stillFailingProvider = new FakeInvoiceProvider;
        $stillFailingProvider->shouldFail = true;
        $this->app->instance(InvoiceProvider::class, $stillFailingProvider);

        Invoice::create([
            'billing_account_id' => $this->billingAccount()->id,
            'idempotency_key' => 'reconcile-cmd-3',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Failed,
            'failure_reason' => 'Tartósan hibás adat.',
            'currency' => 'HUF',
            'subtotal' => 0,
            'tax' => 0,
            'total' => 1000,
        ]);

        $this->artisan('invoices:reconcile')->assertSuccessful();

        Mail::assertNothingSent();
    }
}
