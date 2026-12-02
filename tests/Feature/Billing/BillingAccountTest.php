<?php

namespace Tests\Feature\Billing;

use App\DTOs\BillingAddressData;
use App\Models\BillingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_has_incomplete_billing_details_without_an_address(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);

        $this->assertFalse($account->hasCompleteBillingDetails());
    }

    public function test_it_has_incomplete_billing_details_without_a_name(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => '',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $this->assertFalse($account->hasCompleteBillingDetails());
    }

    public function test_it_has_complete_billing_details_with_name_and_address(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $this->assertTrue($account->hasCompleteBillingDetails());
    }

    public function test_billing_address_round_trips_through_the_cast(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Fő utca 1.'),
        ]);

        $fresh = $account->fresh();

        $this->assertInstanceOf(BillingAddressData::class, $fresh->billing_address);
        $this->assertSame('HU', $fresh->billing_address->countryCode);
        $this->assertSame('Budapest', $fresh->billing_address->city);
    }

    public function test_provider_customer_ref_is_null_until_remembered(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);

        $this->assertNull($account->providerCustomerRef('billingo'));

        $account->rememberProviderCustomerRef('billingo', 'partner-123');

        $this->assertSame('partner-123', $account->fresh()->providerCustomerRef('billingo'));
    }

    /**
     * Az első számlához létrehozott provider-ügyfél (Billingo partner) a
     * kiállításkori adatokat őrzi - név- vagy címváltozás után a következő
     * számla új ügyfelet kap a friss adatokkal.
     *
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function changedCustomerDetails(): array
    {
        return [
            'name' => [['name' => 'Új Név Kft.']],
            'tax number' => [['tax_number' => '12345678-1-42']],
            'billing email' => [['email' => 'uj-szamla@example.com']],
            'address' => [['billing_address' => new BillingAddressData('HU', '6720', 'Szeged', 'Kárász u. 1.')]],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('changedCustomerDetails')]
    public function test_changing_the_customer_details_forgets_the_provider_customer_ref(array $changes): void
    {
        $account = $this->accountWithRememberedRef();

        $account->update($changes);

        $this->assertNull($account->fresh()->providerCustomerRef('billingo'));
    }

    /**
     * A MySQL a JSON oszlopot normalizálva adja vissza - a változatlan cím
     * újramentése (pl. a számlázási űrlap ismételt elküldése) nem eldobandó
     * változás.
     */
    public function test_saving_the_same_customer_details_keeps_the_provider_customer_ref(): void
    {
        $account = $this->accountWithRememberedRef();

        $account->update([
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);

        $this->assertSame('partner-123', $account->fresh()->providerCustomerRef('billingo'));
    }

    private function accountWithRememberedRef(): BillingAccount
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.'),
        ]);
        $account->rememberProviderCustomerRef('billingo', 'partner-123');

        return $account->fresh();
    }

    public function test_remembering_a_ref_for_one_provider_does_not_overwrite_another(): void
    {
        $account = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Kft.',
        ]);

        $account->rememberProviderCustomerRef('billingo', 'billingo-ref');
        $account->rememberProviderCustomerRef('szamlazz', 'szamlazz-ref');

        $fresh = $account->fresh();
        $this->assertSame('billingo-ref', $fresh->providerCustomerRef('billingo'));
        $this->assertSame('szamlazz-ref', $fresh->providerCustomerRef('szamlazz'));
    }
}
