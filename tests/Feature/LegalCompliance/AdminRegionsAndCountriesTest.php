<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A jogi régiók és országok admin-szerkesztése (App\Http\Controllers\Admin\
 * AdminComplianceController). A régió és az ország törlése védett: egy nem
 * üres régió vagy egy dokumentumhoz kötött ország törlése a hozzá tartozó
 * ÁSZF-verziókat is érintené.
 */
class AdminRegionsAndCountriesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function europe(): LegalRegion
    {
        return LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
    }

    private function hungaryIn(LegalRegion $region): LegalCountry
    {
        return LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
    }

    /**
     * Az ország -> régió térkép cache-e (LegalCountry::getRegionsForCountries()) -
     * egy régió- vagy országváltozás után ki kell ürülnie, különben a régi
     * hozzárendelés akár egy óráig érvényben maradna.
     */
    private function warmRegionsForCountriesCache(): string
    {
        $cacheKey = config('legal-compliance.cache_keys.regions_for_countries');
        Cache::put($cacheKey, ['HU' => 'EU'], 3600);

        return $cacheKey;
    }

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('legal-compliance.admin::regions.index'))->assertForbidden();
        $this->actingAs($user)->post(route('legal-compliance.admin::regions.store'), ['name' => 'Asia', 'code' => 'AS'])->assertForbidden();
        $this->assertNull(LegalRegion::where('code', 'AS')->first());
    }

    public function test_the_region_list_shows_the_regions(): void
    {
        $this->europe();

        $response = $this->actingAs($this->admin())->get(route('legal-compliance.admin::regions.index'));

        $response->assertViewIs('legal-compliance.admin.regions');
        $response->assertSee('Europe');
    }

    public function test_storing_a_region_creates_it(): void
    {
        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::regions.index'))
            ->post(route('legal-compliance.admin::regions.store'), ['name' => 'United States', 'code' => 'US']);

        $response->assertRedirect(route('legal-compliance.admin::regions.index'));
        $response->assertSessionHas('success', __('legal-compliance.admin.region_added'));
        $this->assertDatabaseHas('legal_regions', ['name' => 'United States', 'code' => 'US']);
    }

    public function test_storing_a_region_with_an_existing_code_is_rejected(): void
    {
        $this->europe();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::regions.index'))
            ->post(route('legal-compliance.admin::regions.store'), ['name' => 'Europe 2', 'code' => 'EU']);

        $response->assertSessionHasErrors('code');
        $this->assertSame(1, LegalRegion::where('code', 'EU')->count());
    }

    public function test_updating_a_region_saves_it_and_clears_the_country_region_cache(): void
    {
        $region = $this->europe();
        $cacheKey = $this->warmRegionsForCountriesCache();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::regions.index'))
            ->put(route('legal-compliance.admin::regions.update', $region->id), ['name' => 'European Union', 'code' => 'EX']);

        $response->assertSessionHas('success', __('legal-compliance.admin.region_updated'));
        $region->refresh();
        $this->assertSame('European Union', $region->name);
        $this->assertSame('EX', $region->code);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_resubmitting_a_region_unchanged_keeps_the_country_region_cache(): void
    {
        $region = $this->europe();
        $cacheKey = $this->warmRegionsForCountriesCache();

        $this->actingAs($this->admin())->put(route('legal-compliance.admin::regions.update', $region->id), ['name' => 'Europe', 'code' => 'EU']);

        $this->assertTrue(Cache::has($cacheKey));
    }

    public function test_deleting_a_region_that_still_has_countries_is_blocked(): void
    {
        $region = $this->europe();
        $this->hungaryIn($region);

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::regions.index'))
            ->delete(route('legal-compliance.admin::regions.destroy', $region->id));

        $response->assertSessionHas('error', __('legal-compliance.admin.region_delete_blocked'));
        $this->assertModelExists($region);
        $this->assertSame(1, LegalCountry::where('code', 'HU')->count());
    }

    public function test_deleting_an_empty_region_removes_it_and_clears_the_country_region_cache(): void
    {
        $region = $this->europe();
        $cacheKey = $this->warmRegionsForCountriesCache();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::regions.index'))
            ->delete(route('legal-compliance.admin::regions.destroy', $region->id));

        $response->assertSessionHas('success', __('legal-compliance.admin.region_deleted'));
        $this->assertModelMissing($region);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_the_country_list_shows_the_countries_with_their_region(): void
    {
        $this->hungaryIn($this->europe());

        $response = $this->actingAs($this->admin())->get(route('legal-compliance.admin::countries.index'));

        $response->assertViewIs('legal-compliance.admin.countries');
        $response->assertSeeInOrder(['Hungary', 'Europe']);
    }

    public function test_storing_a_country_creates_it_and_clears_the_country_region_cache(): void
    {
        $region = $this->europe();
        $cacheKey = $this->warmRegionsForCountriesCache();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::countries.index'))
            ->post(route('legal-compliance.admin::countries.store'), [
                'name' => 'Austria',
                'code' => 'AT',
                'legal_region_id' => $region->id,
                'default_locale' => 'de',
            ]);

        $response->assertSessionHas('success', __('legal-compliance.admin.country_added'));
        $this->assertDatabaseHas('legal_countries', ['code' => 'AT', 'legal_region_id' => $region->id, 'default_locale' => 'de']);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_storing_a_country_with_an_unknown_iso_code_is_rejected(): void
    {
        $region = $this->europe();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::countries.index'))
            ->post(route('legal-compliance.admin::countries.store'), [
                'name' => 'Nowhere',
                'code' => 'XX',
                'legal_region_id' => $region->id,
                'default_locale' => 'hu',
            ]);

        $response->assertSessionHasErrors('code');
        $this->assertNull(LegalCountry::where('code', 'XX')->first());
    }

    public function test_updating_a_country_moves_it_to_another_region_and_clears_the_country_region_cache(): void
    {
        $country = $this->hungaryIn($this->europe());
        $otherRegion = LegalRegion::create(['name' => 'Rest of the world', 'code' => 'ROW']);
        $cacheKey = $this->warmRegionsForCountriesCache();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::countries.index'))
            ->put(route('legal-compliance.admin::countries.update', $country->id), [
                'name' => 'Hungary',
                'code' => 'HU',
                'legal_region_id' => $otherRegion->id,
                'default_locale' => 'en',
            ]);

        $response->assertSessionHas('success', __('legal-compliance.admin.country_updated'));
        $country->refresh();
        $this->assertSame($otherRegion->id, $country->legal_region_id);
        $this->assertSame('en', $country->default_locale);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_deleting_a_country_with_a_document_version_is_blocked(): void
    {
        $country = $this->hungaryIn($this->europe());
        $document = LegalDocument::create(['type' => 'privacy_policy', 'legal_region_id' => null, 'version' => 1, 'is_published' => true]);
        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => $country->id,
            'title' => 'Adatkezelési tájékoztató',
            'content' => 'Tartalom',
            'url' => 'https://example.test/privacy',
        ]);

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::countries.index'))
            ->delete(route('legal-compliance.admin::countries.destroy', $country->id));

        $response->assertSessionHas('error', __('legal-compliance.admin.country_delete_blocked'));
        $this->assertModelExists($country);
    }

    public function test_deleting_a_country_without_documents_removes_it_and_clears_the_country_region_cache(): void
    {
        $country = $this->hungaryIn($this->europe());
        $cacheKey = $this->warmRegionsForCountriesCache();

        $response = $this->actingAs($this->admin())->from(route('legal-compliance.admin::countries.index'))
            ->delete(route('legal-compliance.admin::countries.destroy', $country->id));

        $response->assertSessionHas('success', __('legal-compliance.admin.country_deleted'));
        $this->assertModelMissing($country);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_the_document_type_overview_renders(): void
    {
        $response = $this->actingAs($this->admin())->get(route('legal-compliance.admin::documents.index'));

        $response->assertViewIs('legal-compliance.admin.document-index');
    }

    /**
     * Egy elírt (nem numerikus) azonosító korábban a controller int-típusos paraméterén
     * 500-at adott.
     */
    public function test_a_non_numeric_id_is_not_found(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->delete('/admin/compliance/regions/abc')->assertNotFound();
        $this->actingAs($admin)->put('/admin/compliance/countries/abc', [])->assertNotFound();
        $this->actingAs($admin)->post('/admin/compliance/documents/publish/abc')->assertNotFound();
    }

    public function test_an_unknown_document_type_is_not_found(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/compliance/documents/nincs-ilyen')->assertNotFound();
        $this->actingAs($admin)->post('/admin/compliance/documents/nincs-ilyen', ['version' => 1, 'countries' => []])->assertNotFound();
        $this->actingAs($admin)->get('/admin/compliance/documents/terms/abc')->assertNotFound();
    }
}
