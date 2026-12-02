<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceProvider;
use App\DTOs\BillingAddressData;
use App\Jobs\CreateInvoiceJob;
use App\Jobs\CreatePendingInvoiceJob;
use App\Jobs\RecordInvoiceCardCountryJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use App\Services\VatRateResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CreatePendingInvoiceJobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A sync queue a CreateInvoiceJob-ot (és utána az ArchiveInvoicePdfJob-ot)
     * azonnal lefuttatja - fake provider nélkül egy helyi, Billingo-kulcsos
     * .env mellett valódi számla menne ki a Billingóhoz, fake disk nélkül
     * pedig a számla-PDF a valódi S3 bucketbe kerülne (CI-ben, ahol nincs
     * S3, a put() elszáll).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        Storage::fake('s3_invoices');
    }

    public function test_it_creates_a_pending_invoice_and_dispatches_create_invoice_job(): void
    {
        Bus::fake([CreateInvoiceJob::class, RecordInvoiceCardCountryJob::class]);

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-1',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_1',
            stripeSubscriptionId: null,
            paidAt: Carbon::parse('2026-10-01 10:00:00'),
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $invoice = Invoice::where('idempotency_key', 'pending-job-1')->firstOrFail();
        $this->assertSame(2000, $invoice->total);
        $this->assertSame('2026-10-01 10:00:00', $invoice->paid_at->format('Y-m-d H:i:s'));

        Bus::assertDispatched(
            CreateInvoiceJob::class,
            fn (CreateInvoiceJob $job) => $job->invoiceId === $invoice->id,
        );
    }

    /**
     * Ha a hívó (StripeWebhookController) egy ténylegesen Stripe Tax-szal
     * számolt kulcsot ad át, azt kell ráírni a tételre - NEM a
     * config('invoicing.default_vat_rate') hardcode-olt értékét.
     */
    /**
     * A számlázási adatok a fióktörlés után is megmaradnak (megőrzési
     * kötelezettség), és a törlés előtt kifizetett, csak utána feldolgozott
     * fizetésről is számla jár.
     */
    public function test_it_invoices_the_payment_of_a_deleted_account(): void
    {
        Bus::fake([CreateInvoiceJob::class, RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $user->delete();

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'deleted-account-payment',
            amount: 3500,
            currency: 'huf',
            description: 'Előfizetés megújítása',
            stripePaymentIntentId: 'pi_deleted',
            stripeSubscriptionId: 'sub_deleted',
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame(3500, Invoice::where('idempotency_key', 'deleted-account-payment')->sole()->total);
    }

    public function test_it_uses_the_given_vat_rate_instead_of_the_config_default(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        config(['invoicing.default_vat_rate' => '27%']);

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-vat-1',
            amount: 2380,
            currency: 'eur',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_vat_1',
            stripeSubscriptionId: null,
            vatRate: '19%',
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $invoice = Invoice::where('idempotency_key', 'pending-job-vat-1')->firstOrFail();
        $this->assertSame('19%', $invoice->items()->value('vat_rate'));
    }

    /**
     * Ha nincs adott vatRate (null - pl. automatic_tax nem volt bekapcsolva
     * a checkout-on), a config alapértelmezettjére kell esnie, változatlanul.
     */
    public function test_it_falls_back_to_the_config_default_vat_rate_when_none_is_given(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        config(['invoicing.default_vat_rate' => '27%']);

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-vat-2',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_vat_2',
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $invoice = Invoice::where('idempotency_key', 'pending-job-vat-2')->firstOrFail();
        $this->assertSame('27%', $invoice->items()->value('vat_rate'));
    }

    /**
     * Stripe automatic_tax nélkül (nincs adott vatRate) a vevő számlázási
     * címének országa alapján, a config('invoicing.vat_rates') táblából
     * kell venni a kulcsot - lásd App\Services\VatRateResolver.
     */
    public function test_it_uses_the_country_vat_rate_table_when_no_stripe_rate_is_given(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        config(['invoicing.default_vat_rate' => '27%', 'invoicing.vat_rates' => ['DE' => '19%']]);

        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-vat-3',
            amount: 2380,
            currency: 'eur',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_vat_3',
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $invoice = Invoice::where('idempotency_key', 'pending-job-vat-3')->firstOrFail();
        $this->assertSame('19%', $invoice->items()->value('vat_rate'));
    }

    /**
     * A korábban szinkron, a webhook-kezelőben elnyelt eset (lásd
     * CreatePendingInvoiceJob docblockja) - a user nem adott meg számlázási
     * adatot, ez NEM hiba, csak nem keletkezik Invoice, és nem dobódik
     * kivétel (a queue ne próbálja újra ugyanazokkal az adatokkal).
     */
    public function test_it_is_a_no_op_without_a_complete_billing_profile(): void
    {
        Bus::fake([CreateInvoiceJob::class]);

        $user = User::factory()->create();

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-2',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_2',
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame(0, Invoice::count());
        Bus::assertNotDispatched(CreateInvoiceJob::class);
    }

    public function test_it_is_a_no_op_for_a_zero_amount(): void
    {
        $user = User::factory()->create();

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-3',
            amount: 0,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_3',
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame(0, Invoice::count());
    }

    public function test_it_is_a_no_op_for_an_unknown_user(): void
    {
        (new CreatePendingInvoiceJob(
            userId: 999999,
            idempotencyKey: 'pending-job-4',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_4',
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame(0, Invoice::count());
    }

    /**
     * Ugyanazzal az idempotency key-jel duplán lefuttatva (pl. queue retry
     * egy sikeresen feldolgozott üzeneten) nem szabad két Invoice-t
     * létrehoznia - lásd InvoiceService::createPendingInvoice() idempotenciáját.
     */
    public function test_it_is_idempotent_for_the_same_idempotency_key(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $job = new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-5',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: 'pi_5',
            stripeSubscriptionId: null,
        );

        $service = app(InvoiceService::class);
        $vatRateResolver = app(VatRateResolver::class);
        $job->handle($service, $vatRateResolver);
        $job->handle($service, $vatRateResolver);

        $this->assertSame(1, Invoice::where('idempotency_key', 'pending-job-5')->count());
    }

    /**
     * A számla a vevő helyének bizonyítékait őrzi: a számlázási cím országát
     * (ebből lett az áfakulcs) és a checkout indításakor felismert országot -
     * a kártya országát egy külön job kéri le a Stripe-tól.
     */
    public function test_it_records_the_location_evidence_and_queues_the_card_country_lookup(): void
    {
        Bus::fake([CreateInvoiceJob::class, RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Max Mustermann',
            'billing_address' => new BillingAddressData('de', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-evidence',
            amount: 2380,
            currency: 'eur',
            description: 'Előfizetés',
            stripePaymentIntentId: 'pi_evidence',
            stripeSubscriptionId: 'sub_evidence',
            requestCountry: 'AT',
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $invoice = Invoice::where('idempotency_key', 'pending-job-evidence')->sole();
        $this->assertSame('DE', $invoice->tax_country);
        $this->assertSame('AT', $invoice->ip_country);
        $this->assertNull($invoice->card_country);

        Bus::assertDispatched(
            RecordInvoiceCardCountryJob::class,
            fn (RecordInvoiceCardCountryJob $job) => $job->invoiceId === $invoice->id && $job->dbConnection === $invoice->getConnectionName(),
        );
    }

    /**
     * A megújításnál nincs a usertől érkező kérés: az előfizetést indító
     * checkout országa marad a bizonyíték.
     */
    public function test_a_renewal_takes_the_ip_country_of_the_subscriptions_earlier_invoice(): void
    {
        Bus::fake([CreateInvoiceJob::class, RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $billingAccount->invoices()->create([
            'idempotency_key' => 'first-period',
            'provider' => 'billingo',
            'currency' => 'HUF',
            'total' => 399000,
            'stripe_subscription_id' => 'sub_renewing',
            'ip_country' => 'HU',
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'second-period',
            amount: 399000,
            currency: 'huf',
            description: 'Előfizetés megújítása',
            stripePaymentIntentId: 'pi_renewal',
            stripeSubscriptionId: 'sub_renewing',
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame('HU', Invoice::where('idempotency_key', 'second-period')->sole()->ip_country);
    }

    public function test_it_does_not_queue_the_card_country_lookup_without_a_payment_intent(): void
    {
        Bus::fake([CreateInvoiceJob::class, RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        (new CreatePendingInvoiceJob(
            userId: $user->id,
            idempotencyKey: 'pending-job-no-pi',
            amount: 2000,
            currency: 'huf',
            description: 'Egyszeri fizetés',
            stripePaymentIntentId: null,
            stripeSubscriptionId: null,
        ))->handle(app(InvoiceService::class), app(VatRateResolver::class));

        Bus::assertNotDispatched(RecordInvoiceCardCountryJob::class);
    }
}
