<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\LegalComplianceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regressziós teszt: korábban a `document_types` configban 'marketing'
 * szerepelt (lásd config/legal-compliance.php, lang/en/legal-compliance.php),
 * miközben a teljes elfogadás-ellenőrző logika (checkbox blade-ek,
 * EnsureLegalCompliance middleware, PublicComplianceController::accept())
 * mindenhol 'marketing_consent'-et várt. Emiatt egy az admin felületen
 * (/admin/compliance/documents/marketing) létrehozott dokumentum SOHA nem
 * jelent volna meg elfogadandó checkboxként, és a middleware sosem
 * kényszerítette volna ki az elfogadását - a marketing-hozzájárulás funkció
 * ténylegesen halott lett volna.
 */
class MarketingConsentCheckpointTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Gyors, közvetlen regresszió-jelző: ha ez az érték valaha visszacsúszna
     * 'marketing'-re (vagy bármi másra, ami nem egyezik a kódban mindenhol
     * hardkódolt 'marketing_consent' stringgel), ez a teszt azonnal jelez,
     * még mielőtt a lenti, teljes flow-t tesztelő esetek elbuknának.
     */
    public function test_document_types_config_uses_the_same_type_string_as_the_consent_checking_logic(): void
    {
        $this->assertContains('marketing_consent', config('legal-compliance.document_types'));
    }

    private function seedMarketingConsentDocument(int $version = 1): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        $marketingDocument = LegalDocument::create([
            'type' => 'marketing_consent',
            'legal_region_id' => null,
            'version' => $version,
            'is_published' => true,
        ]);

        LegalDocumentCountry::create([
            'legal_document_id' => $marketingDocument->id,
            'legal_country_id' => $country->id,
            'title' => 'Marketing',
            'content' => 'Marketing content',
            'url' => 'https://example.test/marketing_consent',
        ]);
    }

    public function test_checkpoint_requires_the_new_version_of_a_previously_accepted_marketing_consent(): void
    {
        $this->seedMarketingConsentDocument(version: 2);

        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => ['marketing_consent' => 1],
        ]);

        $response = $this->actingAs($user)->get('/compliance/checkpoint');

        $response->assertOk();
        $response->assertViewHas('required', fn (array $required) => $required['marketing_consent'] === 2);
    }

    /**
     * A marketing hozzájárulás önkéntes: aki sosem járult hozzá, azt a
     * checkpoint nem tarthatja fogva - korábban a nem kötelező checkbox
     * kihagyása után minden kérés újra a checkpointra irányított.
     */
    public function test_a_user_who_never_consented_to_marketing_is_not_sent_to_the_checkpoint(): void
    {
        $this->seedMarketingConsentDocument();

        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    public function test_a_withdrawn_marketing_consent_is_not_requested_again_after_a_new_version(): void
    {
        $this->seedMarketingConsentDocument();
        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => ['marketing_consent' => 1],
        ]);
        $this->actingAs($user)->delete(route('account.marketing-consent.destroy'));
        $newVersion = LegalDocument::create(['type' => 'marketing_consent', 'legal_region_id' => null, 'version' => 2, 'is_published' => true]);
        LegalDocumentCountry::create([
            'legal_document_id' => $newVersion->id,
            'legal_country_id' => LegalCountry::where('code', 'HU')->value('id'),
            'title' => 'Marketing v2',
            'content' => 'Marketing content v2',
            'url' => 'https://example.test/marketing_consent_v2',
        ]);
        LegalDocument::flushLatestVersionsCache();
        $this->assertSame(2, app(LegalComplianceService::class)->getPublishedDocuments('HU')['marketing_consent']['version']);

        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    /**
     * Regresszió: az EnsureProfileIsComplete a checkpointról a profilra, az
     * EnsureLegalCompliance a profilról a checkpointra irányított - hiányos
     * profilú, elfogadatlan dokumentumú usernél végtelen átirányítási kör.
     */
    public function test_checkpoint_is_reachable_for_a_user_with_an_incomplete_profile(): void
    {
        $this->seedMarketingConsentDocument(version: 2);

        $user = User::factory()->withoutProfile()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => ['marketing_consent' => 1],
        ]);

        $this->actingAs($user)->get('/profile')->assertRedirect(route('legal-compliance::checkpoint'));
        $this->actingAs($user)->get('/compliance/checkpoint')->assertOk();
    }

    public function test_checkpoint_does_not_require_an_already_accepted_marketing_consent_document(): void
    {
        $this->seedMarketingConsentDocument();

        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => ['marketing_consent' => 1],
        ]);

        $response = $this->actingAs($user)->get('/compliance/checkpoint');

        // Nincs más publikált dokumentum ebben a tesztben (privacy_policy/terms
        // hiányzik) - ha a marketing_consent-et sem kéri már, a checkpoint
        // átirányít a config('legal-compliance.redirect_after_checkpoint')-re.
        $response->assertRedirect(route('home'));
    }

    /**
     * Regressziós teszt: a `default_country_code` NULL a legtöbb éles
     * usernél (a countryCode-alapú URL-feloldás sosem történt meg
     * regisztrációkor) - a LegalComplianceService::getPublishedDocuments() ilyenkor a
     * 'route' kulcsot egyáltalán nem tette be a $published tömbbe (mert a
     * LegalDocument::getLatestVersions() lekérdezése countryCode nélkül az
     * 'url' oszlopot sem SELECT-eli), a checkpoint.blade.php viszont
     * feltétel nélkül olvasta ($published['privacy_policy']['route']) -
     * "Undefined array key" hiba, ami Illuminate\View\ViewException-ként
     * 500-at dobott minden NULL country_code-ú usernek.
     */
    public function test_checkpoint_does_not_crash_for_a_user_without_a_default_country_code(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);

        LegalDocument::create([
            'type' => 'privacy_policy',
            'legal_region_id' => null,
            'version' => 1,
            'is_published' => true,
        ]);

        LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 1,
            'is_published' => true,
        ]);

        $user = User::factory()->create([
            'default_country_code' => null,
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $response = $this->actingAs($user)->get('/compliance/checkpoint');

        $response->assertOk();
        $response->assertViewHas('published', function (array $published) {
            return array_key_exists('route', $published['privacy_policy'])
                && $published['privacy_policy']['route'] === null;
        });
    }

    public function test_accepting_the_marketing_consent_checkbox_records_it_on_the_user(): void
    {
        $this->seedMarketingConsentDocument();

        $user = User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'marketing_consent' => '1',
        ]);

        $response->assertRedirect(route('home'));

        $this->assertSame(1, $user->fresh()->accepted_compliance['marketing_consent'] ?? null);
    }
}
