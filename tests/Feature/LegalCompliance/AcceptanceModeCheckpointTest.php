<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * config('legal-compliance.acceptance_mode') (checkboxes / single_checkbox /
 * implicit) hatását fedi le - lásd a config docblockját. A marketing_consent
 * minden módban önálló, sosem kötelező checkbox kell maradjon (GDPR-consent,
 * nem vonható be a kötelező privacy_policy/terms elfogadásba) - lásd
 * MarketingConsentCheckpointTest a marketing_consent megjelenésének/naplózásának
 * alapeseteivel.
 */
class AcceptanceModeCheckpointTest extends TestCase
{
    use RefreshDatabase;

    private function seedDocuments(bool $withMarketingConsent = false): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        $privacyDocument = LegalDocument::create([
            'type' => 'privacy_policy',
            'legal_region_id' => null,
            'version' => 1,
            'is_published' => true,
        ]);
        LegalDocumentCountry::create([
            'legal_document_id' => $privacyDocument->id,
            'legal_country_id' => $country->id,
            'title' => 'Privacy',
            'content' => 'Privacy content',
            'url' => 'https://example.test/privacy_policy',
        ]);

        $termsDocument = LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 1,
            'is_published' => true,
        ]);
        LegalDocumentCountry::create([
            'legal_document_id' => $termsDocument->id,
            'legal_country_id' => $country->id,
            'title' => 'Terms',
            'content' => 'Terms content',
            'url' => 'https://example.test/terms',
        ]);

        if ($withMarketingConsent) {
            $marketingDocument = LegalDocument::create([
                'type' => 'marketing_consent',
                'legal_region_id' => null,
                'version' => 1,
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
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);
    }

    public function test_checkboxes_mode_renders_a_terms_checkbox_and_only_a_notice_for_the_privacy_policy(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();

        $response = $this->actingAs($this->makeUser())->get('/compliance/checkpoint');

        $response->assertOk();
        $response->assertDontSee('name="privacy_policy"', false);
        $response->assertSee('name="terms"', false);
        $response->assertDontSee('name="accept_all"', false);
        $response->assertSee(trans('legal-compliance.headings.privacy_policy'));
    }

    public function test_checkboxes_mode_requires_only_the_terms_checkbox(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();

        $response = $this->actingAs($this->makeUser())->post('/compliance/accept', []);

        $response->assertSessionHasErrors('terms');
        $response->assertSessionDoesntHaveErrors('privacy_policy');
    }

    public function test_checkboxes_mode_accepts_the_terms_and_logs_the_shown_privacy_policy_version(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'terms' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $compliance = $user->fresh()->accepted_compliance;
        $this->assertSame(1, $compliance['privacy_policy']);
        $this->assertSame(1, $compliance['terms']['EU']);
    }

    /**
     * Regressziós teszt: a users.default_country_code a legtöbb éles usernél
     * NULL (lásd LegalComplianceService::getPublishedDocuments() docblockja ugyanezt a
     * jelenséget) - a PublicComplianceController::accept() ezt közvetlenül
     * továbbadta a LegalComplianceService::logAcceptance()-nek, ami korábban nem-
     * nullable `string $countryCode` paraméterrel TypeError-t dobott minden
     * ilyen usernél egy dokumentum elfogadásakor (lásd a testvér
     * 2026_08_30_190000_make_legal_acceptances_region_code_nullable
     * migrációt - ugyanaz a jelenség a region_code-nál, ugyanaz a megoldás).
     */
    public function test_checkboxes_mode_accepts_for_a_user_without_a_default_country_code(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = User::factory()->create([
            'default_country_code' => null,
            'default_region_code' => 'EU',
            'accepted_compliance' => null,
        ]);

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'terms' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $compliance = $user->fresh()->accepted_compliance;
        $this->assertSame(1, $compliance['privacy_policy']);
        $this->assertSame(1, $compliance['terms']['EU']);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $user->id,
            'type' => 'privacy_policy',
            'country_code' => null,
        ]);
    }

    /**
     * Ha az ÁSZF-et a user már elfogadta, és csak az adatkezelési tájékoztató
     * új verziója esedékes, nincs mit pipálni: tudomásulvétel gomb van, és a
     * beküldés naplózza a megjelenített verziót.
     */
    public function test_only_a_pending_privacy_policy_shows_no_checkbox_and_the_submit_acknowledges_it(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments();
        $user = $this->makeUser();
        $user->forceFill(['accepted_compliance' => ['terms' => ['EU' => 1]]])->save();

        $this->actingAs($user)->get('/compliance/checkpoint')
            ->assertOk()
            ->assertDontSee('name="terms"', false)
            ->assertDontSee('name="privacy_policy"', false)
            ->assertSee(trans('legal-compliance.acknowledge_policies'));

        $this->actingAs($user)->post('/compliance/accept', [])->assertRedirect(route('home'));

        $this->assertSame(1, $user->fresh()->accepted_compliance['privacy_policy']);
        $this->assertDatabaseHas('legal_acceptances', ['user_id' => $user->id, 'type' => 'privacy_policy']);
    }

    public function test_single_checkbox_mode_renders_the_same_terms_checkbox_as_checkboxes_mode(): void
    {
        config(['legal-compliance.acceptance_mode' => 'single_checkbox']);
        $this->seedDocuments();

        $response = $this->actingAs($this->makeUser())->get('/compliance/checkpoint');

        $response->assertOk();
        $response->assertSee('name="terms"', false);
        $response->assertDontSee('name="accept_all"', false);
        $response->assertDontSee('name="privacy_policy"', false);
    }

    public function test_single_checkbox_mode_requires_the_terms_checkbox(): void
    {
        config(['legal-compliance.acceptance_mode' => 'single_checkbox']);
        $this->seedDocuments();

        $response = $this->actingAs($this->makeUser())->post('/compliance/accept', []);

        $response->assertSessionHasErrors('terms');
    }

    public function test_single_checkbox_mode_accepts_both_documents_with_the_terms_checkbox(): void
    {
        config(['legal-compliance.acceptance_mode' => 'single_checkbox']);
        $this->seedDocuments();
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'terms' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $compliance = $user->fresh()->accepted_compliance;
        $this->assertSame(1, $compliance['privacy_policy']);
        $this->assertSame(1, $compliance['terms']['EU']);
    }

    public function test_implicit_mode_renders_no_checkbox_for_the_mandatory_documents(): void
    {
        config(['legal-compliance.acceptance_mode' => 'implicit']);
        $this->seedDocuments();

        $response = $this->actingAs($this->makeUser())->get('/compliance/checkpoint');

        $response->assertOk();
        $response->assertDontSee('name="privacy_policy"', false);
        $response->assertDontSee('name="terms"', false);
        $response->assertDontSee('name="accept_all"', false);
    }

    public function test_implicit_mode_accepts_both_documents_from_a_bare_form_submit(): void
    {
        config(['legal-compliance.acceptance_mode' => 'implicit']);
        $this->seedDocuments();
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', []);

        $response->assertRedirect(route('home'));
        $compliance = $user->fresh()->accepted_compliance;
        $this->assertSame(1, $compliance['privacy_policy']);
        $this->assertSame(1, $compliance['terms']['EU']);
    }

    public function test_marketing_consent_is_optional_in_checkboxes_mode(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedDocuments(withMarketingConsent: true);
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'terms' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
    }

    public function test_marketing_consent_is_optional_in_single_checkbox_mode(): void
    {
        config(['legal-compliance.acceptance_mode' => 'single_checkbox']);
        $this->seedDocuments(withMarketingConsent: true);
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', [
            'terms' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
    }

    public function test_marketing_consent_is_optional_in_implicit_mode(): void
    {
        config(['legal-compliance.acceptance_mode' => 'implicit']);
        $this->seedDocuments(withMarketingConsent: true);
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post('/compliance/accept', []);

        $response->assertRedirect(route('home'));
        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
    }
}
