<?php

namespace Tests\Feature\Refunds;

use App\DTOs\BillingAddressData;
use App\Enums\RefundReason;
use App\Models\BillingAccount;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\RefundPolicies\DefaultRefundPolicy;
use App\Services\RefundPolicies\EuDigitalNonConformityRefundPolicy;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use App\Services\RefundPolicies\UsIllinoisRenewalErrorRefundPolicy;
use App\Services\RefundPolicies\UsMaineUnauthorizedRefundPolicy;
use App\Services\RefundPolicies\UsNewYorkPriceIncreaseRefundPolicy;
use App\Services\RefundPolicyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RefundPolicyResolverTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?string, ?string, RefundReason, class-string}>
     */
    public static function jurisdictions(): array
    {
        return [
            'EU elállás' => ['HU', null, RefundReason::StatutoryWithdrawal, EuWithdrawalRefundPolicy::class],
            'EU hibás digitális szolgáltatás' => ['HU', null, RefundReason::DigitalServiceNonConformity, EuDigitalNonConformityRefundPolicy::class],
            'EU egyéb ok' => ['HU', null, RefundReason::Goodwill, DefaultRefundPolicy::class],
            'nem EU régió, elállás' => ['CA', null, RefundReason::StatutoryWithdrawal, DefaultRefundPolicy::class],
            'Maine jogosulatlan megújítás' => ['US', 'ME', RefundReason::UnauthorizedRenewal, UsMaineUnauthorizedRefundPolicy::class],
            'New York áremelés' => ['US', 'NY', RefundReason::UndisclosedPriceIncrease, UsNewYorkPriceIncreaseRefundPolicy::class],
            'Illinois jogosulatlan megújítás' => ['US', 'IL', RefundReason::UnauthorizedRenewal, UsIllinoisRenewalErrorRefundPolicy::class],
            'Maine, más ok' => ['US', 'ME', RefundReason::UndisclosedPriceIncrease, DefaultRefundPolicy::class],
            'US állam nélkül' => ['US', null, RefundReason::UnauthorizedRenewal, DefaultRefundPolicy::class],
            'fel nem vett ország' => ['JP', null, RefundReason::StatutoryWithdrawal, DefaultRefundPolicy::class],
            'ország nélkül' => [null, null, RefundReason::StatutoryWithdrawal, DefaultRefundPolicy::class],
        ];
    }

    #[DataProvider('jurisdictions')]
    public function test_picks_the_policy_for_the_jurisdiction_and_reason(?string $country, ?string $state, RefundReason $reason, string $expectedPolicy): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $canada = LegalRegion::create(['name' => 'Canada', 'code' => 'CA']);
        LegalCountry::create(['legal_region_id' => $canada->id, 'name' => 'Canada', 'code' => 'CA', 'default_locale' => 'en']);

        $policy = (new RefundPolicyResolver)->resolve($country, $state, $reason);

        $this->assertInstanceOf($expectedPolicy, $policy);
    }

    public function test_the_billing_address_decides_the_jurisdiction_before_the_registered_country(): void
    {
        $user = User::factory()->create(['default_country_code' => 'HU']);
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('US', '10001', 'New York', '5th Ave 1.', state: 'NY'),
        ]);

        $this->assertSame(['US', 'NY'], (new RefundPolicyResolver)->jurisdictionOf($user));
    }

    public function test_without_a_billing_address_the_registered_country_is_the_jurisdiction(): void
    {
        $user = User::factory()->create(['default_country_code' => 'HU']);

        $this->assertSame(['HU', null], (new RefundPolicyResolver)->jurisdictionOf($user));
    }

    /**
     * Az admin visszatérítés a számla fiókjából indul - törölt usernél a fiók
     * usere (SoftDeletes) null, ilyenkor is a számlázási cím dönt.
     */
    public function test_the_billing_account_of_a_deleted_user_still_yields_its_billing_address(): void
    {
        $user = User::factory()->create(['default_country_code' => 'HU']);
        $billingAccount = BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Teszt Elek',
            'billing_address' => new BillingAddressData('DE', '10115', 'Berlin', 'Unter den Linden 1.'),
        ]);
        $user->delete();

        $this->assertSame(['DE', null], (new RefundPolicyResolver)->jurisdictionOfBillingAccount($billingAccount->fresh()));
    }
}
