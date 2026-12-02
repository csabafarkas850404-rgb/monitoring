<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceCancellationProvider;
use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\ProviderInvoiceResult;
use App\DTOs\TaxData;
use App\Enums\InvoicePaymentMethod;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Exceptions\InvoiceProviderUnavailableException;
use App\Exceptions\MissingBillingDetailsException;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Tests\TestCase;

class InvoiceServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeInvoiceProvider $fakeProvider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeProvider = new FakeInvoiceProvider;
        $this->app->instance(InvoiceProvider::class, $this->fakeProvider);
    }

    private function billingAccount(bool $withAddress = true): BillingAccount
    {
        $user = User::factory()->create();

        return BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'tax_number' => $withAddress ? '12345678-1-42' : null,
            'billing_address' => $withAddress
                ? new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.')
                : null,
        ]);
    }

    /**
     * @return InvoiceItemData[]
     */
    private function items(int $unitPrice = 3500): array
    {
        return [
            new InvoiceItemData('Előfizetés', 1, 'db', $unitPrice, 'gross', new TaxData('27%')),
        ];
    }

    public function test_it_throws_when_billing_account_has_no_address(): void
    {
        $account = $this->billingAccount(withAddress: false);

        $this->expectException(MissingBillingDetailsException::class);

        $this->app->make(InvoiceService::class)->createPendingInvoice(
            $account,
            'idempotency-1',
            $this->items(),
            InvoicePaymentMethod::Card,
        );
    }

    public function test_it_creates_a_pending_invoice_with_correct_amount_split(): void
    {
        $account = $this->billingAccount();

        $invoice = $this->app->make(InvoiceService::class)->createPendingInvoice(
            $account,
            'idempotency-2',
            $this->items(3500),
            InvoicePaymentMethod::Card,
        );

        $this->assertSame(InvoiceStatus::Pending, $invoice->status);
        $this->assertSame(InvoiceType::Invoice, $invoice->type);
        // 3500 bruttó, 27% áfa -> nettó 2756, áfa 744, bruttó 3500
        $this->assertSame(2756, $invoice->subtotal);
        $this->assertSame(744, $invoice->tax);
        $this->assertSame(3500, $invoice->total);
        $this->assertCount(1, $invoice->items);
    }

    public function test_it_is_idempotent_for_the_same_idempotency_key(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $first = $service->createPendingInvoice($account, 'idempotency-3', $this->items(), InvoicePaymentMethod::Card);
        $second = $service->createPendingInvoice($account, 'idempotency-3', $this->items(), InvoicePaymentMethod::Card);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Invoice::count());
    }

    public function test_it_issues_a_pending_invoice_through_the_provider(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-4', $this->items(), InvoicePaymentMethod::Card);
        $issued = $service->issueInvoice($invoice);

        $this->assertSame(InvoiceStatus::Issued, $issued->status);
        $this->assertNotNull($issued->provider_invoice_id);
        $this->assertNotNull($issued->invoice_number);
        $this->assertNotNull($issued->issued_at);
        $this->assertArrayHasKey($issued->provider_invoice_id, $this->fakeProvider->createdInvoices);
    }

    public function test_the_gross_total_issued_at_the_provider_is_stored_next_to_the_collected_total(): void
    {
        $service = $this->app->make(InvoiceService::class);
        $this->fakeProvider->grossTotalOverride = 3499;

        $invoice = $service->createPendingInvoice($this->billingAccount(), 'idempotency-provider-total', $this->items(), InvoicePaymentMethod::Card);
        $issued = $service->issueInvoice($invoice);

        $this->assertSame(3499, $issued->fresh()->provider_total);
        $this->assertNotSame($issued->total, $issued->fresh()->provider_total);
    }

    /**
     * A számla késve is kiállítódhat (Billingo-kiesés, újrapróbálás): a
     * teljesítési dátum ilyenkor is a fizetés napja - korábban a kiállításé.
     */
    public function test_the_fulfillment_date_is_the_payment_date_not_the_issue_date(): void
    {
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($this->billingAccount(), 'paid-earlier', $this->items(), InvoicePaymentMethod::Card, paidAt: Carbon::parse('2026-10-01 10:00:00'));
        $this->travelTo('2026-10-04 12:00:00');

        $issued = $service->issueInvoice($invoice);

        $this->assertSame('2026-10-01 10:00:00', $this->fakeProvider->createdInvoices[$issued->provider_invoice_id]['data']->fulfillmentDate->format('Y-m-d H:i:s'));
    }

    public function test_an_invoice_without_a_payment_time_is_fulfilled_on_the_issue_date(): void
    {
        $this->travelTo('2026-10-04 12:00:00');
        $service = $this->app->make(InvoiceService::class);

        $issued = $service->issueInvoice($service->createPendingInvoice($this->billingAccount(), 'no-payment-time', $this->items(), InvoicePaymentMethod::Card));

        $this->assertSame('2026-10-04', $this->fakeProvider->createdInvoices[$issued->provider_invoice_id]['data']->fulfillmentDate->format('Y-m-d'));
    }

    public function test_issuing_falls_back_to_the_users_account_email_when_billing_account_has_none(): void
    {
        $account = $this->billingAccount();
        $this->assertNull($account->email);
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-email-fallback', $this->items(), InvoicePaymentMethod::Card);
        $issued = $service->issueInvoice($invoice);

        $sentTo = $this->fakeProvider->createdInvoices[$issued->provider_invoice_id]['data']->customer->emails;
        $this->assertSame([$account->user->email], $sentTo);
    }

    public function test_issuing_an_already_issued_invoice_is_a_no_op(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-5', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);
        $providerInvoiceIdAfterFirstIssue = $invoice->fresh()->provider_invoice_id;

        $service->issueInvoice($invoice->fresh());

        $this->assertSame(1, count($this->fakeProvider->createdInvoices));
        $this->assertSame($providerInvoiceIdAfterFirstIssue, $invoice->fresh()->provider_invoice_id);
    }

    /**
     * Szimulálja azt az esetet, amikor a Billingo-hívás sikeres volt, de az
     * EZT követő helyi véglegesítés (status -> issued) elhasalt (pl.
     * DB-kapcsolat megszakadt pont akkor) - lásd issueInvoice() docblockja.
     * A provider_invoice_id checkpoint miatt egy újrapróbálkozásnak NEM
     * szabad még egy számlát létrehoznia Billingónál.
     */
    public function test_retrying_after_a_local_failure_does_not_duplicate_the_invoice_at_the_provider(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-11', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        $providerInvoiceId = $invoice->fresh()->provider_invoice_id;
        $this->assertCount(1, $this->fakeProvider->createdInvoices);

        // A checkpoint (provider_invoice_id) megmaradt, de a "status" sosem
        // állt "issued"-re - mintha a lenti update() hasalt volna el.
        Invoice::where('id', $invoice->id)->update(['status' => InvoiceStatus::Pending]);

        $result = $service->issueInvoice($invoice->fresh());

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame($providerInvoiceId, $result->provider_invoice_id);
        $this->assertCount(1, $this->fakeProvider->createdInvoices);
    }

    /**
     * A provider kiállította a számlát, de a válasz elveszett (timeout, 5xx):
     * az újrapróbálás a korábbi kísérlet dokumentumát veszi át, nem állít ki
     * egy második, a NAV-nak is bejelentett számlát.
     */
    public function test_a_retry_after_a_lost_provider_response_adopts_the_already_issued_invoice(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($account, 'stripe_invoice:in_lost', $this->items(), InvoicePaymentMethod::Card);
        $this->fakeProvider->loseNextResponse = true;

        try {
            $service->issueInvoice($invoice->fresh());
            $this->fail('Az elveszett válasznak tranziens hibát kell dobnia.');
        } catch (InvoiceProviderUnavailableException) {
            $this->assertSame(InvoiceStatus::Pending, $invoice->fresh()->status);
            $this->assertNotNull($invoice->fresh()->provider_attempted_at);
        }

        $result = $service->issueInvoice($invoice->fresh());

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertCount(1, $this->fakeProvider->createdInvoices);
        $this->assertSame(array_key_first($this->fakeProvider->createdInvoices), $result->provider_invoice_id);
    }

    /**
     * Az újrapróbálás csak akkor találja meg a korábbi dokumentumot, ha
     * ugyanannál az ügyfélnél keres - ezért az ügyfél a kiállítás előtt
     * mentődik, nem csak a sikeres kiállítás után.
     */
    public function test_the_provider_customer_is_remembered_before_the_invoice_is_issued(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($account, 'idempotency-customer-first', $this->items(), InvoicePaymentMethod::Card);
        $this->fakeProvider->loseNextResponse = true;

        try {
            $service->issueInvoice($invoice->fresh());
        } catch (InvoiceProviderUnavailableException) {
        }

        $this->assertSame(array_key_first($this->fakeProvider->customers), $account->fresh()->providerCustomerRef($invoice->provider));
        $this->assertCount(1, $this->fakeProvider->customers);
    }

    public function test_a_retried_partial_credit_note_adopts_the_already_issued_document(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);
        $invoice = $service->createPendingInvoice($account, 'idempotency-pcn-lost', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'stripe_refund:re_lost');
        $this->fakeProvider->loseNextResponse = true;

        try {
            $service->issuePartialCreditNote($creditNote);
        } catch (InvoiceProviderUnavailableException) {
        }

        $issued = $service->issuePartialCreditNote($creditNote->fresh());

        $this->assertSame(InvoiceStatus::Issued, $issued->status);
        $this->assertCount(1, $this->fakeProvider->partialCreditNoteInvoiceIds);
    }

    /**
     * Ha egy másik folyamat épp dolgozik ugyanezen a számlán (tartja a
     * zárat), issueInvoice() nem szabad hogy megpróbálja párhuzamosan is
     * feldolgozni - lásd issueInvoice() docblockja a Cache::lock()-ról.
     */
    public function test_a_lock_held_by_another_process_prevents_concurrent_issuance(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-12', $this->items(), InvoicePaymentMethod::Card);

        $lock = Cache::lock("invoice_issue:{$invoice->id}", 300);
        $this->assertTrue($lock->get());

        try {
            $result = $service->issueInvoice($invoice->fresh());

            $this->assertSame(InvoiceStatus::Pending, $result->status);
            $this->assertCount(0, $this->fakeProvider->createdInvoices);
        } finally {
            $lock->release();
        }
    }

    public function test_it_cancels_an_issued_invoice_and_creates_a_linked_credit_note(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-6', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice);

        $creditNote = $service->cancelInvoice($invoice->fresh(), 'ügyfél kérésére');

        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->cancelled_at);

        $this->assertSame(InvoiceType::CreditNote, $creditNote->type);
        $this->assertSame($invoice->id, $creditNote->related_invoice_id);
        $this->assertSame(-3500, $creditNote->total);
        $this->assertSame(InvoiceStatus::Issued, $creditNote->status);
    }

    /**
     * Két KÜLÖN, egymástól független modellpéldány ugyanarra a sorra -
     * mintha két konkurens folyamat (pl. egy queue-retry ÉS egy admin által
     * kézzel indított sztornó) egyszerre próbálná sztornózni ugyanazt a
     * számlát. A második hívásnak a MEGLÉVŐ credit note-ot kell
     * visszaadnia, nem szabad újra hívnia a providert - lásd cancelInvoice()
     * docblockja.
     */
    public function test_cancelling_an_invoice_twice_with_separate_instances_does_not_duplicate_the_credit_note(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-13', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        $instanceA = Invoice::find($invoice->id);
        $instanceB = Invoice::find($invoice->id);

        $creditNoteA = $service->cancelInvoice($instanceA, 'ok');
        $creditNoteB = $service->cancelInvoice($instanceB, 'ok');

        $this->assertSame($creditNoteA->id, $creditNoteB->id);
        $this->assertCount(1, $this->fakeProvider->cancelledInvoiceIds);
        $this->assertSame(1, Invoice::where('type', InvoiceType::CreditNote)->count());
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
    }

    /**
     * Ha egy másik folyamat épp dolgozik ugyanezen a számla sztornózásán
     * (tartja a zárat), cancelInvoice() nem szabad hogy megpróbálja
     * párhuzamosan is feldolgozni.
     */
    public function test_a_lock_held_by_another_process_prevents_concurrent_cancellation(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-14', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());
        $issued = $invoice->fresh();

        $lock = Cache::lock("invoice_cancel:{$issued->id}", 300);
        $this->assertTrue($lock->get());

        try {
            $this->expectException(LogicException::class);
            $service->cancelInvoice($issued);
        } finally {
            $lock->release();
        }
    }

    public function test_it_creates_a_pending_partial_credit_note_for_a_refund(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-9', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        // 3500 bruttó, 27% áfa -> nettó 2756, áfa 744 (lásd fenti teszt). Az
        // időszak felének megfelelő 1750-es visszatérítésnél az áfa-arány is
        // felezve kerekítve: 744 * 0.5 = 372.
        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'idempotency-9:refund:test');

        $this->assertSame(InvoiceType::CreditNote, $creditNote->type);
        $this->assertSame($invoice->id, $creditNote->related_invoice_id);
        $this->assertSame(InvoiceStatus::Pending, $creditNote->status);
        $this->assertSame(-1750, $creditNote->total);
        $this->assertSame(-372, $creditNote->tax);
        $this->assertSame(-1378, $creditNote->subtotal);
        $this->assertNull($creditNote->provider_invoice_id);
        $this->assertSame(1, $creditNote->items()->count());
    }

    public function test_it_issues_a_pending_partial_credit_note_at_the_provider(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-9b', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'idempotency-9b:refund:test');
        $issued = $service->issuePartialCreditNote($creditNote);

        $this->assertSame(InvoiceStatus::Issued, $issued->status);
        $this->assertNotNull($issued->provider_invoice_id);
        $this->assertNotNull($issued->invoice_number);
        $this->assertNotNull($issued->issued_at);
        $this->assertCount(1, $this->fakeProvider->partialCreditNoteInvoiceIds);
    }

    public function test_partial_credit_note_is_idempotent_for_the_same_key(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-10', $this->items(3500), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        $first = $service->createPendingPartialCreditNote($invoice->fresh(), 1000, 'idempotency-10:refund:test');
        $second = $service->createPendingPartialCreditNote($invoice->fresh(), 1000, 'idempotency-10:refund:test');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Invoice::where('type', InvoiceType::CreditNote)->count());

        $service->issuePartialCreditNote($first);
        $secondIssueAttempt = $service->issuePartialCreditNote($second->fresh());

        $this->assertSame(InvoiceStatus::Issued, $secondIssueAttempt->status);
        $this->assertCount(1, $this->fakeProvider->partialCreditNoteInvoiceIds);
    }

    public function test_it_refuses_to_issue_a_partial_credit_note_when_the_active_provider_does_not_support_it(): void
    {
        $account = $this->billingAccount();

        $unsupportedProvider = new class implements InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }
        };

        $invoice = $this->app->make(InvoiceService::class)->createPendingInvoice($account, 'idempotency-9c', $this->items(3500), InvoicePaymentMethod::Card);
        $this->app->make(InvoiceService::class)->issueInvoice($invoice->fresh());

        $this->app->instance(InvoiceProvider::class, $unsupportedProvider);
        $service = $this->app->make(InvoiceService::class);

        $creditNote = $service->createPendingPartialCreditNote($invoice->fresh(), 1750, 'idempotency-9c:refund:test');

        $this->expectException(LogicException::class);

        $service->issuePartialCreditNote($creditNote);
    }

    public function test_it_prevents_cancelling_a_pending_invoice(): void
    {
        $account = $this->billingAccount();
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-7', $this->items(), InvoicePaymentMethod::Card);

        $this->expectException(LogicException::class);

        $service->cancelInvoice($invoice);
    }

    public function test_it_refuses_to_cancel_when_the_active_provider_does_not_support_cancellation(): void
    {
        $account = $this->billingAccount();

        // Egy minimális provider, ami CSAK az InvoiceProvider interfészt implementálja -
        // szimulálja azt az esetet, amikor egy jövőbeli provider nem támogatja a sztornózást.
        $cancellationUnsupportedProvider = new class implements InvoiceProvider
        {
            public function createInvoice(CreateInvoiceData $data): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult('ext_1', 'INV-1', 'issued');
            }

            public function retrieveInvoice(string $providerInvoiceId): ProviderInvoiceResult
            {
                return new ProviderInvoiceResult($providerInvoiceId, 'INV-1', 'issued');
            }
        };

        $this->assertNotInstanceOf(InvoiceCancellationProvider::class, $cancellationUnsupportedProvider);

        $this->app->instance(InvoiceProvider::class, $cancellationUnsupportedProvider);
        $service = $this->app->make(InvoiceService::class);

        $invoice = $service->createPendingInvoice($account, 'idempotency-8', $this->items(), InvoicePaymentMethod::Card);
        $service->issueInvoice($invoice->fresh());

        $this->expectException(LogicException::class);

        $service->cancelInvoice($invoice->fresh());
    }
}
