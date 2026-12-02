<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * LegalComplianceService::resetTempRegionIfBackHome() két hívási pontját fedi le:
 * App\Listeners\HandleUserTempRegionListener (login-kor) és
 * App\Http\Middleware\EnsureLegalCompliance (minden /home látogatáskor).
 *
 * Regresszió 1: a temp_region_code korábban CSAK login-kor állt vissza a
 * default_region_code-ra, ha a user épp otthonról jelentkezett be - egy
 * hosszan élő, kijelentkezés nélküli session esetén (a user hazautazik,
 * de nem lép ki/be) örökre "beragadt" volna a korábbi ideiglenes régiónál.
 *
 * Regresszió 2: a login-kori reset korábban nyers tömb-eléréssel
 * (`$regionsForCountries[$requestCountryCode]` `?? null` nélkül) kereste ki
 * a kérés országát - egy legal_countries táblában nem szereplő országkóddal
 * (pl. X-Country-Code fejléc egy ismeretlen országra) érkező login
 * "Undefined array key" hibával elszállt volna minden olyan usernél, akinek
 * a default_region_code-ja épp eltér a temp_region_code-jától.
 */
class TempRegionResetTest extends TestCase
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

    public function test_login_from_the_default_region_resets_a_stale_temp_region_code(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'US',
        ]);

        $response = $this->withHeaders(['X-Country-Code' => 'HU'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/home');
        $this->assertSame('EU', $user->fresh()->temp_region_code);
    }

    public function test_login_from_a_non_default_region_does_not_touch_the_temp_region_code(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'US',
        ]);

        $response = $this->withHeaders(['X-Country-Code' => 'US'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/home');
        $this->assertSame('US', $user->fresh()->temp_region_code);
    }

    public function test_login_with_an_unrecognized_country_does_not_crash(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'US',
        ]);

        $response = $this->withHeaders(['X-Country-Code' => 'XX'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('US', $user->fresh()->temp_region_code);
    }

    public function test_visiting_home_resets_a_stale_temp_region_code_without_a_fresh_login(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'EU',
        ]);

        // A user "elutazik" - a temp_region_code közvetlenül US-re állítva,
        // login nélkül (ugyanaz, mintha a region.store végpontot hívta
        // volna korábban egy utazás megerősítésekor - lásd RegionCheckTest).
        $user->update(['temp_region_code' => 'US']);

        $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'HU'])
            ->get('/home');

        $this->assertSame('EU', $user->fresh()->temp_region_code);
    }

    public function test_visiting_home_from_a_non_default_region_does_not_touch_the_temp_region_code(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'US',
        ]);

        $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/home');

        $this->assertSame('US', $user->fresh()->temp_region_code);
    }

    /**
     * Regressziós teszt: EnsureLegalCompliance korábban CSAK a /home route-ra
     * volt rácsatolva (lásd a middleware saját docblockja) - egy user, aki
     * hazatérése után egyenesen /profile-ra navigált (nem /home-ra), a
     * temp_region_code-ja sosem frissült volna. Mostantól a middleware
     * globális 'web' middleware (lásd bootstrap/app.php), ezért ez bármelyik
     * védett route-on lefut, nem csak /home-on.
     */
    public function test_visiting_profile_resets_a_stale_temp_region_code_without_visiting_home(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'US',
        ]);

        $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'HU'])
            ->get('/profile');

        $this->assertSame('EU', $user->fresh()->temp_region_code);
    }

    /**
     * Ugyanaz a regresszió, mint fentebb, de a region-check REDIRECT-en
     * keresztül nézve: egy user, aki sosem látogat el /home-ra, korábban
     * teljesen megkerülhette a régió-ellenőrzést egy másik védett route-on
     * (pl. /profile) keresztül.
     */
    public function test_visiting_a_non_home_route_redirects_to_region_check_when_the_country_does_not_match(): void
    {
        $this->seedHungary();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'EU',
        ]);

        $response = $this->actingAs($user)
            ->withHeaders(['X-Country-Code' => 'US'])
            ->get('/profile');

        $response->assertRedirect(route('legal-compliance::region.check'));
    }
}
