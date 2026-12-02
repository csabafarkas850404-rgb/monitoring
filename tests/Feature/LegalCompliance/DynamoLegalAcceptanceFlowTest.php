<?php

namespace Tests\Feature\LegalCompliance;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\DynamoLegalAcceptance;
use App\Models\LegalAcceptance;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Az éles beállítás (LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=dynamodb, lásd a
 * task definitionöket): a user elfogadásai a DynamoDB legal_acceptances
 * táblájába kerülnek, és az előzmény-oldal onnan olvassa őket. A suite
 * többi része a MySQL-es (eloquent) driverrel fut (phpunit.xml), ezért ez a
 * teszt kifejezetten átváltja, és a saját "_test" DynamoDB-sorait takarítja.
 */
class DynamoLegalAcceptanceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legal-compliance.acceptance.driver' => 'dynamodb']);
        $this->app->forgetInstance(LegalAcceptanceRepository::class);
    }

    protected function tearDown(): void
    {
        DynamoLegalAcceptance::all()->each(fn (DynamoLegalAcceptance $acceptance) => $acceptance->delete());

        parent::tearDown();
    }

    private function seedDocuments(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        foreach (['privacy_policy' => null, 'terms' => $region->id] as $type => $regionId) {
            $document = LegalDocument::create([
                'type' => $type,
                'legal_region_id' => $regionId,
                'version' => 1,
                'is_published' => true,
            ]);
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => $country->id,
                'title' => $type,
                'content' => $type.' content',
                'url' => "https://example.test/{$type}",
            ]);
        }
    }

    public function test_an_accepted_document_is_stored_in_dynamodb_and_shown_in_the_history(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $this->actingAs($user)->post('/compliance/accept', ['privacy_policy' => '1', 'terms' => '1'])
            ->assertRedirect(route('home'));

        $stored = DynamoLegalAcceptance::where('user_id', $user->id)->get();
        $this->assertEqualsCanonicalizing(['privacy_policy', 'terms'], $stored->pluck('type')->all());
        $this->assertSame(0, LegalAcceptance::where('user_id', $user->id)->count());

        $this->actingAs($user)->get('/compliance/history')
            ->assertSeeText(trans('legal-compliance.type_privacy_policy'))
            ->assertSeeText(trans('legal-compliance.type_terms'));
    }

    public function test_the_history_links_each_accepted_document_in_a_new_window(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $this->actingAs($user)->post('/compliance/accept', ['privacy_policy' => '1', 'terms' => '1']);

        $this->actingAs($user)->get('/compliance/history')
            ->assertSee('href="https://example.test/privacy_policy" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('href="https://example.test/terms" target="_blank" rel="noopener noreferrer"', false);
    }

    /**
     * Pentest során talált 500: a history nézet korábban $acceptance->document
     * ->type/->version-t olvasott (lásd a history.blade.php mostani kommentjét) -
     * ha a dokumentumot (vagy a teljes MySQL-adatbázist, pl. migrate:fresh-sel)
     * törölték, de a DynamoDB-s elfogadási előzmény megmaradt (ami a tervezett
     * működés - lásd DynamoLegalAcceptanceRepository::attachDocuments()), a
     * document-relation null, és a közvetlen elérés hibát dobott.
     */
    public function test_the_history_does_not_crash_when_the_accepted_document_no_longer_exists(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $this->actingAs($user)->post('/compliance/accept', ['privacy_policy' => '1', 'terms' => '1']);

        LegalDocument::query()->delete();

        $this->actingAs($user)->get('/compliance/history')
            ->assertOk()
            ->assertSeeText(trans('legal-compliance.type_privacy_policy'))
            ->assertSeeText(trans('legal-compliance.type_terms'));
    }

    public function test_the_document_urls_helper_skips_empty_urls(): void
    {
        $this->seedDocuments();
        $privacy = LegalDocument::where('type', 'privacy_policy')->first();
        $terms = LegalDocument::where('type', 'terms')->first();
        LegalDocumentCountry::where('legal_document_id', $privacy->id)->update(['url' => '']);

        $urls = LegalDocumentCountry::urlsByDocument([$privacy->id, $terms->id, null]);

        $this->assertSame([$terms->id => ['HU' => 'https://example.test/terms']], $urls);
    }
}
