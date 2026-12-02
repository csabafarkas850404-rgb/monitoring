<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStoreDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_localization_is_copied_to_every_country_of_the_region_with_the_same_locale(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $germany = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Germany', 'code' => 'DE', 'default_locale' => 'de']);
        $austria = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Austria', 'code' => 'AT', 'default_locale' => 'de']);
        $america = LegalRegion::create(['name' => 'America', 'code' => 'US']);
        $germanInAmerica = LegalCountry::create(['legal_region_id' => $america->id, 'name' => 'Germany (US)', 'code' => 'XG', 'default_locale' => 'de']);

        $this->actingAs(User::factory()->admin()->create(['default_region_code' => 'EU']))
            ->post(route('legal-compliance.admin::documents.store', 'terms'), [
                'legal_region_id' => $europe->id,
                'version' => 1,
                'countries' => [
                    $hungary->id => ['title' => 'ÁSZF', 'content' => '<p>magyar</p>'],
                    $germany->id => ['title' => 'AGB', 'content' => '<p>deutsch</p>'],
                ],
            ])
            ->assertSessionHas('success');

        $localizations = LegalDocument::sole()->countries()->get()->keyBy('legal_country_id');

        $this->assertEqualsCanonicalizing([$hungary->id, $germany->id, $austria->id], $localizations->keys()->all());
        $this->assertSame('AGB', $localizations[$austria->id]->title);
        $this->assertSame($localizations[$germany->id]->content, $localizations[$austria->id]->content);
        $this->assertArrayNotHasKey($germanInAmerica->id, $localizations);
    }

    /**
     * A legfrissebb dokumentum a legnagyobb verziószámú publikált (lásd
     * LegalDocument::scopeLatestPublished()) - egy nem nagyobb számú tervezet
     * publikálva sem lépne érvénybe, ezért fel sem vihető.
     */
    public function test_a_draft_version_not_above_the_latest_published_one_is_rejected(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        LegalDocument::create(['type' => 'terms', 'legal_region_id' => $europe->id, 'version' => 2, 'is_published' => true]);

        $response = $this->actingAs(User::factory()->admin()->create(['default_region_code' => 'EU']))
            ->post(route('legal-compliance.admin::documents.store', 'terms'), [
                'legal_region_id' => $europe->id,
                'version' => 2,
                'countries' => [$hungary->id => ['title' => 'ÁSZF', 'content' => '<p>magyar</p>']],
            ]);

        $response->assertSessionHasErrors(['version' => __('legal-compliance.admin.version_not_newer', ['latest' => 2])]);
        $this->assertSame(1, LegalDocument::count());
    }

    /**
     * Csak az azonos típus és régió PUBLIKÁLT verziója számít: egy nagyobb
     * számú tervezet vagy egy másik régió ÁSZF-je nem akadályozza.
     */
    public function test_unpublished_drafts_and_other_regions_do_not_raise_the_minimum_version(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $america = LegalRegion::create(['name' => 'America', 'code' => 'US']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        LegalDocument::create(['type' => 'terms', 'legal_region_id' => $europe->id, 'version' => 2, 'is_published' => true]);
        LegalDocument::create(['type' => 'terms', 'legal_region_id' => $europe->id, 'version' => 5, 'is_published' => false]);
        LegalDocument::create(['type' => 'terms', 'legal_region_id' => $america->id, 'version' => 9, 'is_published' => true]);

        $this->actingAs(User::factory()->admin()->create(['default_region_code' => 'EU']))
            ->post(route('legal-compliance.admin::documents.store', 'terms'), [
                'legal_region_id' => $europe->id,
                'version' => 3,
                'countries' => [$hungary->id => ['title' => 'ÁSZF', 'content' => '<p>magyar</p>']],
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('legal_documents', ['type' => 'terms', 'legal_region_id' => $europe->id, 'version' => 3, 'is_published' => false]);
    }
}
