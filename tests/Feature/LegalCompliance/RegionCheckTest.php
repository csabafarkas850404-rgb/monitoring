<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regressziós teszt: a PublicComplianceController::checkRegion()/storeRegion()
 * a kérés országkódját (X-Country-Code fejléc) a régi közvetlen tömb-eléréssel
 * ($countriesAndRegions[$countryCode]) kereste ki a legal_countries táblából
 * származó [countryCode => regionCode] leképezésben - ha a fejlécben megadott
 * ország nem szerepel a legal_countries táblában (pl. a dev seederben csak HU
 * van felvéve, lásd LegalComplianceSeeder), "Undefined array key" hibát
 * dobott, ami 500-at eredményezett. Auth::check()===true mellett ezt a
 * App\Http\Middleware\InterceptInternalErrors elkapta, és a
 * region-check oldal helyett a csomag saját hibabejelentő oldalát jelenítette
 * meg. Ugyanezt a hibát a LegalComplianceService::isCountryInRegion() már
 * `?? null`-lal kezelte - a checkRegion()/storeRegion() erről lemaradt.
 */
class RegionCheckTest extends TestCase
{
    use RefreshDatabase;

    private function seedHungary(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => null,
            'accepted_compliance' => null,
        ]);
    }

    public function test_region_check_page_does_not_crash_for_a_country_missing_from_legal_countries(): void
    {
        $this->seedHungary();

        $response = $this->actingAs($this->makeUser())
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/compliance/region-check');

        $response->assertOk();
        $response->assertSee('US');
    }

    public function test_region_check_page_still_shows_the_real_region_for_a_known_country(): void
    {
        $this->seedHungary();

        $response = $this->actingAs($this->makeUser())
            ->withHeaders(['X-Country-Code' => 'HU'])
            ->get('/compliance/region-check');

        $response->assertOk();
        $response->assertSee('EU');
    }

    public function test_store_region_as_temporary_does_not_crash_for_an_unrecognized_country(): void
    {
        $this->seedHungary();
        $user = $this->makeUser();

        $response = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->post('/compliance/region', ['locationType' => 'temp']);

        $response->assertRedirect(route('legal-compliance::checkpoint'));
        $this->assertNull($user->fresh()->temp_region_code);
    }

    public function test_an_unrecognized_country_cannot_be_set_as_the_permanent_location(): void
    {
        $this->seedHungary();
        $user = $this->makeUser();
        $original = $user->only(['default_region_code', 'default_country_code', 'accepted_compliance']);

        // Ismeretlen ország "otthonként" null régiót adna (a user ÁSZF-je örökre
        // kiesne), ezért a tartós választás elutasított, és nem változik semmi.
        $response = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->post('/compliance/region', ['locationType' => 'default']);

        $response->assertRedirect(route('legal-compliance::region.check'));
        $response->assertSessionHas('error', __('legal-compliance.region_default_unavailable'));
        $this->assertSame($original, $user->fresh()->only(['default_region_code', 'default_country_code', 'accepted_compliance']));
    }

    public function test_the_region_check_page_only_offers_the_temporary_option_for_an_unrecognized_country(): void
    {
        $this->seedHungary();

        $this->actingAs($this->makeUser())
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/compliance/region-check')
            ->assertOk()
            ->assertDontSee('value="default"', false)
            ->assertSee('value="temp"', false);
    }

    public function test_an_invalid_location_type_is_rejected(): void
    {
        $this->seedHungary();

        $this->actingAs($this->makeUser())
            ->withHeaders(['X-Country-Code' => 'HU'])
            ->post('/compliance/region', ['locationType' => 'bármi'])
            ->assertSessionHasErrors('locationType');
    }

    public function test_home_redirect_to_region_check_does_not_end_up_on_the_error_reporter_page(): void
    {
        $this->seedHungary();

        // LegalComplianceService::isCountryInRegion() `?? null`-t ad vissza
        // ismeretlen országra - egy vadonatúj user null temp_region_code-ja
        // emiatt (null === null) "egyezne" bármely ismeretlen országgal, és
        // sosem lépne be a region-check ágba. Ahhoz, hogy ugyanazt a
        // helyzetet reprodukáljuk, amiben a felhasználó ténylegesen
        // belefutott a hibába, a temp_region_code-ot is egy már beállított,
        // valós (US-től eltérő) régiókódra állítjuk.
        $user = $this->makeUser();
        $user->forceFill(['temp_region_code' => 'EU'])->save();

        $response = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/home');

        $response->assertRedirect(route('legal-compliance::region.check'));

        $followUp = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get($response->headers->get('Location'));

        $followUp->assertOk();
        $followUp->assertViewIs('legal-compliance.public.check-region');
    }
}
