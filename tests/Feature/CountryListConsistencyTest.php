<?php

namespace Tests\Feature;

use App\Models\LegalRegion;
use App\Models\User;
use App\Support\Countries;
use App\Support\Localization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Az App\Support\Countries (config/adult-age.php) országlistája az egyetlen
 * forrás - a többi országkód-kulcsú config ennek RÉSZHALMAZA lehet (nem kell
 * minden országot lefednie), de nem hivatkozhat a listán kívüli kódra.
 */
class CountryListConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_country_code_keyed_config_uses_only_known_countries(): void
    {
        $knownCountries = Countries::codes();

        $this->assertSame([], array_values(array_diff(array_keys(config('adult-age.subdivisions')), $knownCountries)), 'adult-age.subdivisions');
        $this->assertSame([], array_values(array_diff(array_keys(config('pricing.currency_by_country')), $knownCountries)), 'pricing.currency_by_country');
        $this->assertSame([], array_values(array_diff(array_keys(config('invoicing.vat_rates')), $knownCountries)), 'invoicing.vat_rates');
        $this->assertSame([], array_values(array_diff(config('invoicing.eu_member_states'), $knownCountries)), 'invoicing.eu_member_states');
        $this->assertSame([], array_values(array_diff(array_keys(config('invoicing.vat_rates')), config('invoicing.eu_member_states'))), 'invoicing.vat_rates ⊆ eu_member_states');
        $this->assertContains(config('legal-compliance.test_country_code'), $knownCountries);
    }

    public function test_every_us_state_with_its_own_age_is_a_known_us_state(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(config('adult-age.subdivisions.US')), array_keys(config('us-states')))));
    }

    public function test_every_known_country_has_a_real_display_name(): void
    {
        foreach (Countries::codes() as $countryCode) {
            $this->assertNotSame($countryCode, Localization::countryName($countryCode, 'en'), "Ismeretlen országkód: {$countryCode}");
        }
    }

    public function test_the_admin_can_only_add_a_known_country_with_a_supported_locale(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('legal-compliance.admin::countries.store'), ['name' => 'Nowhere', 'code' => 'QQ', 'default_locale' => 'xx', 'legal_region_id' => $region->id])
            ->assertSessionHasErrors(['code', 'default_locale']);

        $this->actingAs($admin)
            ->post(route('legal-compliance.admin::countries.store'), ['name' => 'Ausztria', 'code' => 'at', 'default_locale' => 'de', 'legal_region_id' => $region->id])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('legal_countries', ['code' => 'AT', 'default_locale' => 'de']);
    }
}
