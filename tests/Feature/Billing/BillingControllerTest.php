<?php

namespace Tests\Feature\Billing;

use App\DTOs\BillingAddressData;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Stripe\Customer;
use Stripe\StripeClient;
use Tests\TestCase;

class BillingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A BillingController::update() 'country_code' validációja
        // exists:legal_countries,code - enélkül minden 'country_code' => 'hu'
        // adatot küldő teszt validációs hibával térne vissza. Emiatt viszont
        // a globális App\Http\Middleware\EnsureLegalCompliance is "élesedik"
        // - a lenti tesztek ezért User::factory()->compliant()->create()-ot
        // használnak (lásd UserFactory::compliant() docblockja), különben a
        // region-check oldalra irányulnának a vizsgált billing-oldalak helyett.
        LegalCountry::create([
            'legal_region_id' => LegalRegion::create(['name' => 'Europe', 'code' => 'EU'])->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/billing')->assertRedirect(route('login'));
    }

    public function test_edit_renders_without_an_existing_billing_account(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)->get('/billing');

        $response->assertOk();
        $response->assertViewIs('billing.edit');
        $response->assertViewHas('billingAccount', null);
    }

    public function test_edit_prefills_the_company_type_and_name_from_the_profile_without_a_billing_account(): void
    {
        $user = User::factory()->compliant()->create(['name' => 'Kovács Anna']);
        $user->profile->update(['account_type' => 'company', 'company_name' => 'Példa Kft.']);

        $this->actingAs($user)->get('/billing')->assertOk()
            ->assertSee('value="Példa Kft."', false)
            ->assertSee('id="customer_type_company" value="company" checked', false);
    }

    public function test_edit_prefills_the_users_name_for_an_individual_profile(): void
    {
        $user = User::factory()->compliant()->create(['name' => 'Kovács Anna']);
        $user->profile->update(['account_type' => 'individual', 'company_name' => 'Régi Kft.']);

        $this->actingAs($user)->get('/billing')->assertOk()
            ->assertSee('value="Kovács Anna"', false)
            ->assertDontSee('Régi Kft.');
    }

    public function test_edit_loads_for_a_profile_without_an_account_type(): void
    {
        $user = User::factory()->compliant()->create(['name' => 'Kovács Anna']);
        $user->profile->update(['account_type' => null]);

        $this->actingAs($user)->get('/billing')->assertOk()
            ->assertSee('value="Kovács Anna"', false)
            ->assertSee('id="customer_type_individual" value="individual" checked', false);
    }

    public function test_edit_prefers_the_existing_billing_account_over_the_profile(): void
    {
        $user = User::factory()->compliant()->create();
        $user->profile->update(['account_type' => 'company', 'company_name' => 'Profil Kft.']);
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Számlázási Név',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $this->actingAs($user)->get('/billing')->assertOk()
            ->assertSee('value="Számlázási Név"', false)
            ->assertDontSee('Profil Kft.');
    }

    public function test_edit_renders_the_users_existing_billing_account(): void
    {
        $user = User::factory()->compliant()->create();
        $account = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $response = $this->actingAs($user)->get('/billing');

        $response->assertOk();
        $response->assertViewHas('billingAccount', fn (BillingAccount $viewAccount) => $viewAccount->id === $account->id);
    }

    public function test_update_creates_a_billing_account_for_the_user(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Kft.',
            'tax_number' => '12345678-1-42',
            'email' => 'billing@example.com',
            'country_code' => 'hu',
            'post_code' => '1010',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
        ]);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('success');

        $account = BillingAccount::where('user_id', $user->id)->first();
        $this->assertNotNull($account);
        $this->assertSame('Teszt Kft.', $account->name);
        $this->assertSame('HU', $account->billing_address->countryCode);
    }

    /**
     * A Stripe Tax a megújításokat a Stripe Customer címe alapján adózza -
     * a számlázási cím változását oda is át kell vinni.
     */
    public function test_update_syncs_the_changed_address_to_the_stripe_customer_when_stripe_tax_is_on(): void
    {
        config(['services.stripe.automatic_tax_enabled' => true]);

        $user = User::factory()->compliant()->create(['stripe_id' => 'cus_tax']);
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $stripe = Mockery::mock(StripeClient::class);
        $stripe->customers = Mockery::mock();
        $stripe->customers->shouldReceive('update')->once()->with('cus_tax', ['address' => [
            'line1' => 'Dunakanyar krt. 5.',
            'postal_code' => '2000',
            'city' => 'Szentendre',
            'country' => 'HU',
        ]])->andReturn(Customer::constructFrom(['id' => 'cus_tax']));
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Elek',
            'country_code' => 'hu',
            'post_code' => '2000',
            'city' => 'Szentendre',
            'address_line' => 'Dunakanyar krt. 5.',
        ])->assertRedirect(route('billing.edit'));
    }

    public function test_update_overwrites_the_existing_billing_account(): void
    {
        $user = User::factory()->compliant()->create();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Régi Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $this->actingAs($user)->post('/billing', [
            'name' => 'Új Kft.',
            'country_code' => 'hu',
            'post_code' => '2000',
            'city' => 'Szentendre',
            'address_line' => 'Dunakanyar krt. 5.',
        ]);

        $this->assertSame(1, BillingAccount::where('user_id', $user->id)->count());
        $this->assertSame('Új Kft.', BillingAccount::where('user_id', $user->id)->first()->name);
    }

    public function test_update_validates_required_fields(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)->post('/billing', []);

        $response->assertSessionHasErrors(['name', 'country_code', 'post_code', 'city', 'address_line']);
    }

    /**
     * A checkout_intent-et a PaymentController::redirectToBillingIfIncomplete()
     * teszi a session-be, amikor a user egy csomagra kattintott, de nincs
     * (teljes) számlázási adata - lásd PaymentControllerTest. Itt csak azt
     * ellenőrizzük, hogy update() a mentés után ténylegesen továbbadja a
     * vezérlést a checkout-nak (nem a szokásos "elmentve" üzenettel áll meg
     * a /billing oldalon) - magát a sikeres Stripe checkout-ot nem (lásd
     * PaymentControllerTest docblockja), mert az valós Stripe API hívást
     * indítana.
     */
    public function test_update_resumes_a_pending_one_time_checkout_intent_after_saving(): void
    {
        config(['services.stripe.one_time_payment_enabled' => true]);
        $user = User::factory()->compliant()->create();
        session(['checkout_intent' => ['type' => 'one_time']]);

        $response = $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Kft.',
            'country_code' => 'hu',
            'post_code' => '1010',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
        ]);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('checkout_intent');
        $this->assertNotNull(BillingAccount::where('user_id', $user->id)->first());
    }

    public function test_update_does_not_resume_a_one_time_checkout_intent_when_one_time_payment_is_disabled(): void
    {
        config(['services.stripe.one_time_payment_enabled' => false]);
        $user = User::factory()->compliant()->create();
        session(['checkout_intent' => ['type' => 'one_time']]);

        $response = $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Kft.',
            'country_code' => 'hu',
            'post_code' => '1010',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
        ]);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('success', __('billing.saved'));
        $response->assertSessionMissing('checkout_intent');
    }

    public function test_update_resumes_a_pending_subscription_checkout_intent_after_saving(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test']);
        $user = User::factory()->compliant()->create();
        session(['checkout_intent' => ['type' => 'subscription', 'plan' => 'standard', 'immediate_performance' => true]]);

        $response = $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Kft.',
            'country_code' => 'hu',
            'post_code' => '1010',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
        ]);

        $response->assertRedirect(route('payment.choose'));
        $response->assertSessionHas('error');
        $response->assertSessionMissing('checkout_intent');
    }

    public function test_update_shows_the_normal_saved_message_without_a_pending_checkout_intent(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)->post('/billing', [
            'name' => 'Teszt Kft.',
            'country_code' => 'hu',
            'post_code' => '1010',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
        ]);

        $response->assertRedirect(route('billing.edit'));
        $response->assertSessionHas('success');
    }

    public function test_invoices_page_renders_an_empty_list_without_a_billing_account(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->actingAs($user)->get('/billing/invoices');

        $response->assertOk();
        $response->assertViewIs('billing.invoices');
        $response->assertViewHas('invoices', fn ($invoices) => $invoices->isEmpty());
    }

    private function invoiceWithPdf(BillingAccount $billingAccount, ?string $pdfPath = 'invoices/year=2026/month=01/1-ext_1.pdf'): Invoice
    {
        $invoice = Invoice::create([
            'billing_account_id' => $billingAccount->id,
            'idempotency_key' => 'test-'.uniqid(),
            'provider' => 'fake',
            'provider_invoice_id' => 'ext_'.uniqid(),
            'invoice_number' => 'INV-2026-001',
            'status' => 'issued',
            'currency' => 'HUF',
            'total' => 3500,
            'pdf_path' => $pdfPath,
        ]);

        if ($pdfPath) {
            Storage::disk('s3_invoices')->put($pdfPath, '%PDF-1.4 fake content');
        }

        return $invoice;
    }

    public function test_download_invoice_streams_the_archived_pdf(): void
    {
        Storage::fake('s3_invoices');
        $user = User::factory()->compliant()->create();
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $invoice = $this->invoiceWithPdf($billingAccount);

        $response = $this->actingAs($user)->get(route('billing.invoices.download', $invoice));

        $response->assertOk();
        $this->assertStringContainsString('INV-2026-001.pdf', $response->headers->get('content-disposition'));
        $this->assertSame('%PDF-1.4 fake content', $response->streamedContent());
    }

    public function test_download_invoice_is_not_found_without_an_archived_pdf(): void
    {
        Storage::fake('s3_invoices');
        $user = User::factory()->compliant()->create();
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $invoice = $this->invoiceWithPdf($billingAccount, pdfPath: null);

        $this->actingAs($user)->get(route('billing.invoices.download', $invoice))->assertNotFound();
    }

    public function test_download_invoice_is_not_found_for_another_users_invoice(): void
    {
        Storage::fake('s3_invoices');
        $owner = User::factory()->compliant()->create();
        $stranger = User::factory()->compliant()->create();
        $billingAccount = BillingAccount::create([
            'user_id' => $owner->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);
        $invoice = $this->invoiceWithPdf($billingAccount);

        $this->actingAs($stranger)->get(route('billing.invoices.download', $invoice))->assertNotFound();
    }

    public function test_download_invoice_requires_authentication(): void
    {
        $this->get('/billing/invoices/1/download')->assertRedirect(route('login'));
    }
}
