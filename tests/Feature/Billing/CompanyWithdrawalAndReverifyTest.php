<?php

namespace Tests\Feature\Billing;

use App\Contracts\VatNumberVerifier;
use App\DTOs\BillingAddressData;
use App\Enums\VatVerification;
use App\Models\BillingAccount;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Notifications\VatNumberRevokedNotification;
use App\Services\WithdrawalRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CompanyWithdrawalAndReverifyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, VatVerification> */
    private array $results = [];

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        foreach (['HU', 'DE'] as $code) {
            LegalCountry::create(['legal_region_id' => $region->id, 'name' => $code, 'code' => $code, 'default_locale' => 'hu']);
        }
        Cache::flush();

        $test = $this;
        $this->app->instance(VatNumberVerifier::class, new class($test) implements VatNumberVerifier
        {
            public function __construct(private readonly CompanyWithdrawalAndReverifyTest $test) {}

            public function verify(string $country, string $number): VatVerification
            {
                return $this->test->verifyFor($country.$number);
            }
        });
    }

    public function verifyFor(string $vat): VatVerification
    {
        $this->calls[] = $vat;

        return $this->results[$vat] ?? VatVerification::Valid;
    }

    private function account(string $type, string $country = 'HU', ?string $tax = null, $verifiedAt = null): User
    {
        $user = User::factory()->create(['default_country_code' => $country]);
        BillingAccount::create([
            'user_id' => $user->id, 'name' => 'Teszt', 'customer_type' => $type, 'tax_number' => $tax, 'vat_verified_at' => $verifiedAt,
            'billing_address' => new BillingAddressData($country, '1011', 'Város', 'Utca 1.'),
        ]);

        return $user->fresh();
    }

    public function test_a_consumer_in_the_eu_has_the_statutory_withdrawal_right_but_a_company_does_not(): void
    {
        $service = app(WithdrawalRefundService::class);

        $consumer = $this->account('individual');
        $company = $this->account('company', 'HU', '10537914-4-44');

        $this->assertTrue($service->hasStatutoryRight($consumer));
        $this->assertTrue($service->requiresImmediatePerformanceConsent($consumer));
        $this->assertFalse($service->hasStatutoryRight($company));
        $this->assertFalse($service->requiresImmediatePerformanceConsent($company), 'Cégnek nincs azonnali-teljesítési nyilatkozat.');
        $this->assertFalse($service->shouldRefundAutomatically($company));
    }

    public function test_a_user_without_a_billing_account_keeps_the_default_behaviour(): void
    {
        $user = User::factory()->create(['default_country_code' => 'HU']);

        $this->assertTrue(app(WithdrawalRefundService::class)->hasStatutoryRight($user));
    }

    public function test_the_reverification_refreshes_valid_numbers_revokes_invalid_ones_and_keeps_unavailable_ones(): void
    {
        Notification::fake();
        $this->travelTo(now()->startOfSecond());
        $old = now()->subDays(40);
        $valid = $this->account('company', 'DE', 'DE111111111', $old);
        $invalid = $this->account('company', 'DE', 'DE222222222', $old);
        $unavailable = $this->account('company', 'DE', 'DE333333333', $old);
        $fresh = $this->account('company', 'DE', 'DE444444444', now()->subDays(5));
        $unverified = $this->account('company', 'DE', 'DE555555555', null);
        $hungarian = $this->account('company', 'HU', '10537914-4-44', $old);
        $consumer = $this->account('individual', 'DE');
        $this->results = ['DE222222222' => VatVerification::Invalid, 'DE333333333' => VatVerification::Unavailable];

        $this->artisan('billing:reverify-vat')->expectsOutputToContain('1 érvényes, 1 érvénytelen')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['DE111111111', 'DE222222222', 'DE333333333'], $this->calls, 'Csak a régen ellenőrzött, fordított adózású EU-s számokat kérdezi a VIES-től.');
        $this->assertEquals(now(), $valid->billingAccount->fresh()->vat_verified_at);
        $this->assertNull($invalid->billingAccount->fresh()->vat_verified_at);
        $this->assertFalse($invalid->billingAccount->fresh()->isReverseCharge());
        $this->assertSame('DE222222222', $invalid->billingAccount->fresh()->tax_number, 'A szám megmarad, hogy a vevő javíthassa.');
        $this->assertEquals($old, $unavailable->billingAccount->fresh()->vat_verified_at);
        $this->assertNotNull($fresh->billingAccount->fresh()->vat_verified_at);
        $this->assertNull($unverified->billingAccount->fresh()->vat_verified_at);

        Notification::assertSentTo($invalid, VatNumberRevokedNotification::class, fn ($n) => $n->taxNumber === 'DE222222222');
        Notification::assertNotSentTo($valid, VatNumberRevokedNotification::class);
        Notification::assertNotSentTo($unavailable, VatNumberRevokedNotification::class);
    }

    public function test_the_revoked_mail_names_the_number_and_the_consequence(): void
    {
        $mail = (new VatNumberRevokedNotification('DE222222222'))->toMail($this->account('company', 'DE', 'DE222222222'));

        $this->assertStringContainsString('DE222222222', implode(' ', $mail->introLines));
        $this->assertSame(route('billing.edit'), $mail->actionUrl);
    }

    public function test_an_unverified_eu_number_is_not_sent_to_stripe(): void
    {
        $verified = $this->account('company', 'DE', 'DE111111111', now())->billingAccount;
        $unverified = $this->account('company', 'DE', 'DE111111111')->billingAccount;

        $this->assertSame(['type' => 'eu_vat', 'value' => 'DE111111111'], $verified->stripeTaxIdPayload());
        $this->assertNull($unverified->stripeTaxIdPayload());
    }

    public function test_the_reverification_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('billing:reverify-vat')->assertSuccessful();
    }
}
