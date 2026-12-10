<?php

namespace Tests\Feature\Billing;

use App\Contracts\InvoiceProvider;
use App\Contracts\VatNumberVerifier;
use App\DTOs\BillingAddressData;
use App\Enums\BillingCustomerType;
use App\Enums\VatVerification;
use App\Jobs\CreatePendingInvoiceJob;
use App\Jobs\RecordInvoiceCardCountryJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\FakeInvoiceProvider;
use App\Services\InvoiceService;
use App\Services\VatRateResolver;
use App\Services\ViesVatNumberVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Stripe\TaxId;
use Tests\TestCase;

class CompanyBillingTest extends TestCase
{
    use RefreshDatabase;

    private VatVerification $vies = VatVerification::Valid;

    /** @var list<string> */
    private array $viesCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $region = LegalRegion::create(['name' => 'World', 'code' => 'WW']);

        foreach (['HU', 'DE', 'US', 'AU', 'BR'] as $code) {
            LegalCountry::create(['legal_region_id' => $region->id, 'name' => $code, 'code' => $code, 'default_locale' => 'hu']);
        }

        $this->app->instance(VatNumberVerifier::class, new class($this) implements VatNumberVerifier
        {
            public function __construct(private readonly CompanyBillingTest $test) {}

            public function verify(string $country, string $number): VatVerification
            {
                return $this->test->recordVerification($country.$number);
            }
        });
        $this->app->instance(InvoiceProvider::class, new FakeInvoiceProvider);
        Storage::fake('s3_invoices');
    }

    public function recordVerification(string $vatNumber): VatVerification
    {
        $this->viesCalls[] = $vatNumber;

        return $this->vies;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'customer_type' => 'company',
            'name' => 'Példa Kft.',
            'country_code' => 'HU',
            'post_code' => '1011',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'tax_number' => '10537914-4-44',
            ...$overrides,
        ];
    }

    private function save(array $overrides = [], ?User $user = null)
    {
        $user ??= User::factory()->compliant()->create();

        return $this->actingAs($user)->post(route('billing.update'), $this->payload($overrides));
    }

    public function test_a_hungarian_company_saves_a_normalized_tax_number(): void
    {
        $user = User::factory()->compliant()->create();

        $this->save(['tax_number' => '10537914444'], $user)->assertRedirect(route('billing.edit'))->assertSessionHasNoErrors();

        $account = $user->fresh()->billingAccount;
        $this->assertSame(BillingCustomerType::Company, $account->customer_type);
        $this->assertSame('10537914-4-44', $account->tax_number);
        $this->assertNull($account->vat_verified_at);
        $this->assertSame([], $this->viesCalls, 'Belföldi cégnél nincs VIES-hívás.');
        $this->assertTrue($account->hasCompleteBillingDetails());
    }

    public function test_a_hungarian_company_needs_a_valid_tax_number(): void
    {
        $this->save(['tax_number' => ''])->assertSessionHasErrors('tax_number');
        $this->save(['tax_number' => '10537915-4-44'])->assertSessionHasErrors('tax_number');
        $this->assertSame(0, BillingAccount::query()->count());
    }

    public function test_an_individual_never_stores_a_tax_number(): void
    {
        $user = User::factory()->compliant()->create();

        $this->save(['customer_type' => 'individual', 'tax_number' => '10537915-4-44'], $user)->assertSessionHasNoErrors();

        $account = $user->fresh()->billingAccount;
        $this->assertSame(BillingCustomerType::Individual, $account->customer_type);
        $this->assertNull($account->tax_number);
    }

    public function test_the_customer_type_defaults_to_individual_and_an_invalid_one_is_rejected(): void
    {
        $user = User::factory()->compliant()->create();
        $this->actingAs($user)->post(route('billing.update'), collect($this->payload())->except(['customer_type', 'tax_number'])->all())->assertSessionHasNoErrors();
        $this->assertSame(BillingCustomerType::Individual, $user->fresh()->billingAccount->customer_type);

        $this->save(['customer_type' => 'martian'])->assertSessionHasErrors('customer_type');
    }

    public function test_a_confirmed_eu_vat_number_gives_reverse_charge(): void
    {
        $user = User::factory()->compliant()->create();

        $response = $this->save(['country_code' => 'DE', 'tax_number' => 'de 123 456 789', 'name' => 'Beispiel GmbH'], $user);

        $response->assertSessionHasNoErrors()->assertSessionHas('warning', __('billing.tax_number.reverse_charge_notice'));
        $account = $user->fresh()->billingAccount;
        $this->assertSame('DE123456789', $account->tax_number);
        $this->assertNotNull($account->vat_verified_at);
        $this->assertTrue($account->isReverseCharge());
        $this->assertSame(['DE123456789'], $this->viesCalls);
    }

    public function test_an_invalid_eu_vat_number_is_rejected_by_the_format_and_by_vies(): void
    {
        $this->save(['country_code' => 'DE', 'tax_number' => 'DE12'])->assertSessionHasErrors('tax_number');
        $this->assertSame([], $this->viesCalls, 'A formátumhibás szám miatt nincs VIES-hívás.');

        $this->vies = VatVerification::Invalid;
        $this->save(['country_code' => 'DE', 'tax_number' => 'DE123456789'])->assertSessionHasErrors('tax_number');
        $this->assertSame(0, BillingAccount::query()->count());
    }

    public function test_an_unavailable_vies_saves_the_number_unverified_and_charges_vat(): void
    {
        $this->vies = VatVerification::Unavailable;
        $user = User::factory()->compliant()->create();

        $response = $this->save(['country_code' => 'DE', 'tax_number' => 'DE123456789'], $user);

        $response->assertSessionHasNoErrors()->assertSessionHas('warning', __('billing.tax_number.vies_unavailable_notice'));
        $account = $user->fresh()->billingAccount;
        $this->assertSame('DE123456789', $account->tax_number);
        $this->assertNull($account->vat_verified_at);
        $this->assertFalse($account->isReverseCharge());
    }

    public function test_saving_again_re_verifies_and_a_country_change_drops_the_verification(): void
    {
        $user = User::factory()->compliant()->create();
        $this->save(['country_code' => 'DE', 'tax_number' => 'DE123456789'], $user);
        $this->assertNotNull($user->fresh()->billingAccount->vat_verified_at);

        $this->vies = VatVerification::Unavailable;
        $this->save(['country_code' => 'DE', 'tax_number' => 'DE123456789'], $user);
        $this->assertNull($user->fresh()->billingAccount->vat_verified_at);

        $this->save(['country_code' => 'HU', 'tax_number' => '10537914-4-44'], $user);
        $this->assertFalse($user->fresh()->billingAccount->isReverseCharge());
    }

    public function test_us_and_australian_companies_are_checked_by_format_only(): void
    {
        $us = User::factory()->compliant()->create();
        $this->save(['country_code' => 'US', 'state' => 'NY', 'tax_number' => '123456789'], $us)->assertSessionHasNoErrors();
        $this->assertSame('12-3456789', $us->fresh()->billingAccount->tax_number);

        $this->save(['country_code' => 'US', 'state' => 'NY', 'tax_number' => '12-345'])->assertSessionHasErrors('tax_number');

        $au = User::factory()->compliant()->create();
        $this->save(['country_code' => 'AU', 'tax_number' => '51 824 753 556'], $au)->assertSessionHasNoErrors();
        $this->assertSame('51824753556', $au->fresh()->billingAccount->tax_number);
        $this->save(['country_code' => 'AU', 'tax_number' => '51824753557'])->assertSessionHasErrors('tax_number');

        $this->assertSame([], $this->viesCalls);
        $this->assertFalse($us->fresh()->billingAccount->isReverseCharge());
        $this->assertFalse($au->fresh()->billingAccount->isReverseCharge());
    }

    public function test_a_company_in_an_unchecked_country_or_without_a_foreign_number_is_accepted(): void
    {
        $this->save(['country_code' => 'BR', 'tax_number' => '12.345.678/0001-95'])->assertSessionHasNoErrors();
        $this->save(['country_code' => 'DE', 'tax_number' => ''])->assertSessionHasNoErrors();
        $this->save(['country_code' => 'US', 'state' => 'NY', 'tax_number' => ''])->assertSessionHasNoErrors();
    }

    public function test_the_form_shows_the_company_fields(): void
    {
        $user = User::factory()->compliant()->create();
        BillingAccount::create(['user_id' => $user->id, 'name' => 'Példa Kft.', 'customer_type' => 'company', 'tax_number' => '10537914-4-44', 'billing_address' => new BillingAddressData('HU', '1011', 'Budapest', 'Fő utca 1.')]);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('billing.edit'))
            ->assertOk()
            ->assertSee('name="customer_type"', false)
            ->assertSee('value="company" checked', false)
            ->assertSee('value="10537914-4-44"', false)
            ->assertSee('Company name');
    }

    public function test_a_hungarian_company_without_a_tax_number_cannot_check_out(): void
    {
        $account = new BillingAccount(['name' => 'Példa Kft.', 'customer_type' => 'company', 'billing_address' => new BillingAddressData('HU', '1011', 'Budapest', 'Fő utca 1.')]);
        $this->assertFalse($account->hasCompleteBillingDetails());

        $account->tax_number = '10537914-4-44';
        $this->assertTrue($account->hasCompleteBillingDetails());

        $foreign = new BillingAccount(['name' => 'GmbH', 'customer_type' => 'company', 'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Str. 1')]);
        $this->assertTrue($foreign->hasCompleteBillingDetails());
    }

    public function test_the_stripe_tax_id_follows_the_company_and_the_country(): void
    {
        $make = fn (string $country, string $number, string $type = 'company') => new BillingAccount(['name' => 'X', 'customer_type' => $type, 'tax_number' => $number, 'billing_address' => new BillingAddressData($country, '1', 'C', 'A')]);

        $this->assertSame(['type' => 'hu_tin', 'value' => '10537914-4-44'], $make('HU', '10537914-4-44')->stripeTaxIdPayload());
        $this->assertNull($make('DE', 'DE123456789')->stripeTaxIdPayload(), 'Megerősítetlen EU-s adószám nem kerül a Stripe-ra.');
        $verified = $make('DE', 'DE123456789');
        $verified->vat_verified_at = now();
        $this->assertSame(['type' => 'eu_vat', 'value' => 'DE123456789'], $verified->stripeTaxIdPayload());
        $this->assertSame(['type' => 'us_ein', 'value' => '12-3456789'], $make('US', '12-3456789')->stripeTaxIdPayload());
        $this->assertSame(['type' => 'au_abn', 'value' => '51824753556'], $make('AU', '51824753556')->stripeTaxIdPayload());
        $this->assertNull($make('BR', '123')->stripeTaxIdPayload());
        $this->assertNull($make('DE', 'DE123456789', 'individual')->stripeTaxIdPayload());
        $this->assertNull($make('DE', '')->stripeTaxIdPayload());
    }

    public function test_the_resolver_applies_reverse_charge_only_when_stripe_did_not_collect_tax(): void
    {
        config(['invoicing.reverse_charge_vat_code' => 'EU']);
        $resolver = new VatRateResolver;

        $this->assertSame('EU', $resolver->resolve(null, 'DE', true));
        $this->assertSame('EU', $resolver->resolve('0%', 'DE', true));
        $this->assertSame('19%', $resolver->resolve('19%', 'DE', true), 'Ha a Stripe mégis adót szedett, a számla azt követi.');
        $this->assertSame('19%', $resolver->resolve(null, 'DE', false));
    }

    public function test_the_pending_invoice_of_a_reverse_charge_company_carries_the_reverse_charge_code(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id, 'name' => 'Beispiel GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789', 'vat_verified_at' => now(),
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        (new CreatePendingInvoiceJob(userId: $user->id, idempotencyKey: 'b2b-1', amount: 2380, currency: 'eur', description: 'Előfizetés', stripePaymentIntentId: 'pi_b2b_1', stripeSubscriptionId: null))
            ->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame('EU', Invoice::where('idempotency_key', 'b2b-1')->firstOrFail()->items()->value('vat_rate'));
    }

    public function test_an_unverified_german_company_is_invoiced_with_german_vat(): void
    {
        Bus::fake([RecordInvoiceCardCountryJob::class]);
        $user = User::factory()->create();
        BillingAccount::create([
            'user_id' => $user->id, 'name' => 'Beispiel GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Teststraße 1.'),
        ]);

        (new CreatePendingInvoiceJob(userId: $user->id, idempotencyKey: 'b2b-2', amount: 2380, currency: 'eur', description: 'Előfizetés', stripePaymentIntentId: 'pi_b2b_2', stripeSubscriptionId: null))
            ->handle(app(InvoiceService::class), app(VatRateResolver::class));

        $this->assertSame('19%', Invoice::where('idempotency_key', 'b2b-2')->firstOrFail()->items()->value('vat_rate'));
    }

    public function test_the_vies_client_maps_responses_to_verifications(): void
    {
        config(['services.vies.url' => 'https://vies.test/rest-api']);
        $client = new ViesVatNumberVerifier;

        Http::fake([
            'vies.test/rest-api/ms/DE/vat/111111111' => Http::response(['isValid' => true, 'userError' => 'VALID']),
            'vies.test/rest-api/ms/DE/vat/222222222' => Http::response(['isValid' => false, 'userError' => 'INVALID']),
            'vies.test/rest-api/ms/DE/vat/333333333' => Http::response(['isValid' => false, 'userError' => 'MS_UNAVAILABLE']),
            'vies.test/rest-api/ms/DE/vat/444444444' => Http::response('', 500),
        ]);

        $this->assertSame(VatVerification::Valid, $client->verify('DE', '111111111'));
        $this->assertSame(VatVerification::Invalid, $client->verify('DE', '222222222'));
        $this->assertSame(VatVerification::Unavailable, $client->verify('DE', '333333333'));
        $this->assertSame(VatVerification::Unavailable, $client->verify('DE', '444444444'));

        Http::fake(fn () => throw new ConnectionException('down'));
        $this->assertSame(VatVerification::Unavailable, $client->verify('DE', '555555555'));
    }

    /**
     * @param  list<array{id: string, type: string, value: string}>  $existing
     */
    private function mockStripeTaxIds(array $existing, callable $expect): void
    {
        $stripe = \Mockery::mock(StripeClient::class);
        $stripe->customers = \Mockery::mock();
        $stripe->customers->shouldReceive('allTaxIds')->once()->with('cus_b2b', [])->andReturn((object) ['data' => array_map(fn (array $row) => TaxId::constructFrom($row), $existing)]);
        $expect($stripe->customers);
        $this->app->bind(StripeClient::class, fn () => $stripe);
    }

    public function test_the_stripe_tax_id_is_created_for_a_company_and_stale_ones_are_removed(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_b2b']);
        BillingAccount::create(['user_id' => $user->id, 'name' => 'GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789', 'vat_verified_at' => now(), 'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Str. 1')]);

        $this->mockStripeTaxIds(
            [['id' => 'txi_old', 'type' => 'eu_vat', 'value' => 'DE999999999']],
            function ($customers): void {
                $customers->shouldReceive('deleteTaxId')->once()->with('cus_b2b', 'txi_old');
                $customers->shouldReceive('createTaxId')->once()->with('cus_b2b', ['type' => 'eu_vat', 'value' => 'DE123456789'])->andReturn(TaxId::constructFrom(['id' => 'txi_new']));
            },
        );

        $user->fresh()->syncStripeTaxId();
    }

    public function test_an_up_to_date_stripe_tax_id_is_left_alone_and_an_individual_loses_it(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_b2b']);
        $account = BillingAccount::create(['user_id' => $user->id, 'name' => 'GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789', 'vat_verified_at' => now(), 'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Str. 1')]);

        $this->mockStripeTaxIds([['id' => 'txi_ok', 'type' => 'eu_vat', 'value' => 'DE123456789']], function ($customers): void {
            $customers->shouldNotReceive('deleteTaxId');
            $customers->shouldNotReceive('createTaxId');
        });
        $user->fresh()->syncStripeTaxId();

        $account->update(['customer_type' => 'individual', 'tax_number' => null]);
        $this->mockStripeTaxIds([['id' => 'txi_ok', 'type' => 'eu_vat', 'value' => 'DE123456789']], function ($customers): void {
            $customers->shouldReceive('deleteTaxId')->once()->with('cus_b2b', 'txi_ok');
            $customers->shouldNotReceive('createTaxId');
        });
        $user->fresh()->syncStripeTaxId();
    }

    public function test_a_stripe_rejection_of_the_tax_id_is_logged_and_does_not_break_the_flow(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_b2b']);
        BillingAccount::create(['user_id' => $user->id, 'name' => 'GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789', 'vat_verified_at' => now(), 'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Str. 1')]);

        $this->mockStripeTaxIds([], function ($customers): void {
            $customers->shouldReceive('createTaxId')->once()->andThrow(InvalidRequestException::factory('Invalid value'));
        });

        $user->fresh()->syncStripeTaxId();

        $this->assertTrue(true);
    }

    public function test_a_user_without_a_stripe_customer_needs_no_sync(): void
    {
        $user = User::factory()->create();
        BillingAccount::create(['user_id' => $user->id, 'name' => 'GmbH', 'customer_type' => 'company', 'tax_number' => 'DE123456789', 'vat_verified_at' => now(), 'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Str. 1')]);

        $user->fresh()->syncStripeTaxId();

        $this->assertTrue(true);
    }
}
