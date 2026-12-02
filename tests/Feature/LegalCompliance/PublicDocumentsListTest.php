<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Services\LegalComplianceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A publikus jogi dokumentumlista (/compliance/documents/{type}, lásd
 * LegalDocument::showComplianceDocuments()): régiónként a legfrissebb
 * publikált verzió, országonként a saját linkjével.
 */
class PublicDocumentsListTest extends TestCase
{
    use RefreshDatabase;

    private function publish(string $type, int $version, ?LegalRegion $region, LegalCountry $country, ?string $url, bool $published = true): void
    {
        $document = LegalDocument::create([
            'type' => $type,
            'legal_region_id' => $region?->id,
            'version' => $version,
            'is_published' => $published,
        ]);

        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => $country->id,
            'title' => "{$type} v{$version}",
            'content' => "{$type} v{$version}",
            'url' => $url,
        ]);
    }

    public function test_each_region_lists_the_country_links_of_its_latest_published_version(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $usa = LegalRegion::create(['name' => 'United States', 'code' => 'US']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $unitedStates = LegalCountry::create(['legal_region_id' => $usa->id, 'name' => 'United States', 'code' => 'US', 'default_locale' => 'en']);
        $this->publish('terms', 1, $europe, $hungary, 'https://example.test/terms/eu-1');
        $this->publish('terms', 2, $europe, $hungary, 'https://example.test/terms/eu-2');
        $this->publish('terms', 3, $europe, $hungary, 'https://example.test/terms/eu-3-draft', published: false);
        $this->publish('terms', 1, $usa, $unitedStates, 'https://example.test/terms/us-1');

        $response = $this->get(route('legal-compliance::documents.list', ['type' => 'terms']));

        $response->assertOk();
        $response->assertSeeInOrder(['Europe', 'https://example.test/terms/eu-2'], false);
        $response->assertSee('https://example.test/terms/us-1', false);
        $response->assertDontSee('https://example.test/terms/eu-1', false);
        $response->assertDontSee('https://example.test/terms/eu-3-draft', false);
    }

    /**
     * A "legfrissebb" a legnagyobb verziószámú publikált dokumentum - a
     * checkpoint (LegalComplianceService::getPublishedDocuments()) és a
     * publikus lista ugyanazt mutatja akkor is, ha egy kisebb verziót később
     * publikáltak (korábban a checkpoint a legnagyobb id-t vette).
     */
    public function test_the_checkpoint_and_the_public_list_agree_on_the_highest_version_even_if_a_lower_one_was_published_later(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $this->publish('terms', 3, $europe, $hungary, 'https://example.test/terms/eu-3');
        $this->publish('terms', 2, $europe, $hungary, 'https://example.test/terms/eu-2');

        $published = app(LegalComplianceService::class)->getPublishedDocuments('HU');
        $response = $this->get(route('legal-compliance::documents.list', ['type' => 'terms']));

        $this->assertSame(3, $published['terms']['EU']['version']);
        $this->assertSame('https://example.test/terms/eu-3', $published['terms']['EU']['route']);
        $response->assertSee('https://example.test/terms/eu-3', false);
        $response->assertDontSee('https://example.test/terms/eu-2', false);
    }

    public function test_of_two_published_documents_with_the_same_version_the_later_one_counts_everywhere(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $this->publish('privacy_policy', 4, null, $hungary, 'https://example.test/privacy/first');
        $this->publish('privacy_policy', 4, null, $hungary, 'https://example.test/privacy/second');

        $published = app(LegalComplianceService::class)->getPublishedDocuments('HU');
        $response = $this->get(route('legal-compliance::documents.list', ['type' => 'privacy_policy']));

        $this->assertSame('https://example.test/privacy/second', $published['privacy_policy']['route']);
        $response->assertSee('https://example.test/privacy/second', false);
        $response->assertDontSee('https://example.test/privacy/first', false);
    }

    public function test_a_country_without_a_link_is_left_out(): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $this->publish('privacy_policy', 1, null, $hungary, null);

        $this->get(route('legal-compliance::documents.list', ['type' => 'privacy_policy']))
            ->assertOk()
            ->assertSee(__('legal-compliance.no_documents_for_type'));
    }

    public function test_an_unknown_document_type_returns_404(): void
    {
        $this->get('/compliance/documents/unknown-type')->assertNotFound();
    }
}
