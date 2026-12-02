<?php

namespace Tests\Feature\Api;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\AccessGateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * /api/v1/legal/*: régió-ellenőrzés, az esedékes dokumentumok szöveggel,
 * elfogadás és előzmény - a webes PublicComplianceController megfelelői, közös
 * LegalComplianceService mögött. Ezeken oldható fel az API
 * region_check_required / legal_acceptance_required kapuja.
 */
class LegalControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legal-compliance.trust_country_header' => false, 'legal-compliance.test_country_code' => 'HU', 'legal-compliance.acceptance_mode' => 'checkboxes']);
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function seedDocuments(bool $terms = true, bool $marketing = false): void
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        LegalCountry::create(['legal_region_id' => LegalRegion::create(['name' => 'Americas', 'code' => 'US'])->id, 'name' => 'United States', 'code' => 'US', 'default_locale' => 'en']);

        $documents = [['privacy_policy', null], ...($terms ? [['terms', $europe->id]] : []), ...($marketing ? [['marketing_consent', null]] : [])];

        foreach ($documents as [$type, $regionId]) {
            $document = LegalDocument::create(['type' => $type, 'legal_region_id' => $regionId, 'version' => 3, 'is_published' => true]);
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => $hungary->id,
                'title' => "Cím {$type}",
                'content' => "<p>Tartalom {$type}</p>",
                'url' => "https://example.test/{$type}",
            ]);
        }

        LegalDocument::flushLatestVersionsCache();
    }

    private function euUser(array $attributes = []): User
    {
        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'EU',
            ...$attributes,
        ]);
    }

    public function test_every_endpoint_requires_a_token(): void
    {
        $this->getJson('/api/v1/legal/region')->assertUnauthorized();
        $this->postJson('/api/v1/legal/region', ['location_type' => 'default'])->assertUnauthorized();
        $this->getJson('/api/v1/legal/pending')->assertUnauthorized();
        $this->postJson('/api/v1/legal/accept')->assertUnauthorized();
        $this->getJson('/api/v1/legal/history')->assertUnauthorized();
    }

    public function test_the_region_state_reports_whether_the_check_is_required(): void
    {
        $this->seedDocuments();
        $user = $this->euUser();

        $this->getJson('/api/v1/legal/region', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.request_country', 'HU')
            ->assertJsonPath('data.request_region', 'EU')
            ->assertJsonPath('data.default_region_code', 'EU')
            ->assertJsonPath('data.check_required', false);

        config(['legal-compliance.test_country_code' => 'US']);

        $this->getJson('/api/v1/legal/region', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.request_country', 'US')
            ->assertJsonPath('data.request_region', 'US')
            ->assertJsonPath('data.check_required', true);
    }

    public function test_the_region_gate_is_lifted_by_choosing_a_temporary_region(): void
    {
        $this->seedDocuments();
        $user = $this->euUser();
        config(['legal-compliance.test_country_code' => 'US']);

        // A kapu zár: a funkció-végpontok region_check_required-et adnak.
        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'region_check_required');

        $this->postJson('/api/v1/legal/region', ['location_type' => 'temp'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.temp_region_code', 'US')
            ->assertJsonPath('data.default_region_code', 'EU')
            ->assertJsonPath('data.check_required', false);

        $this->assertSame('US', $user->fresh()->temp_region_code);
    }

    public function test_choosing_a_permanent_region_moves_the_default_region_and_resets_the_terms(): void
    {
        $this->seedDocuments();
        $user = $this->euUser(['accepted_compliance' => ['privacy_policy' => 3, 'terms' => ['EU' => 3]]]);
        config(['legal-compliance.test_country_code' => 'US']);
        // Az új országnak is kell szöveg a publikált adatkezelési tájékoztatóhoz (lásd uncoveredDocumentTypes()).
        LegalDocumentCountry::create([
            'legal_document_id' => LegalDocument::where('type', 'privacy_policy')->value('id'),
            'legal_country_id' => LegalCountry::where('code', 'US')->value('id'),
            'title' => 'Privacy',
            'content' => 'Privacy',
            'url' => 'https://example.test/privacy-us',
        ]);

        $this->postJson('/api/v1/legal/region', ['location_type' => 'default'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.default_region_code', 'US')
            ->assertJsonPath('data.default_available', true)
            ->assertJsonPath('data.check_required', false);

        $this->assertSame('US', $user->fresh()->default_region_code);
        $this->assertSame('US', $user->fresh()->default_country_code);
        $this->assertSame(['US' => 0], $user->fresh()->accepted_compliance['terms']);
    }

    public function test_an_invalid_location_type_is_a_validation_error(): void
    {
        $this->seedDocuments();

        $this->postJson('/api/v1/legal/region', ['location_type' => 'valami'], $this->bearer($this->euUser()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location_type');
    }

    public function test_the_pending_documents_come_with_their_text_and_acceptance_mode(): void
    {
        $this->seedDocuments(marketing: false);
        $user = $this->euUser();

        $response = $this->getJson('/api/v1/legal/pending', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.acceptance_mode', 'checkboxes')
            ->assertJsonPath('data.region', 'EU')
            ->assertJsonCount(2, 'data.documents');

        $documents = collect($response->json('data.documents'))->keyBy('type');
        $this->assertEquals(['consent' => 'informational', 'version' => 3, 'title' => 'Cím privacy_policy', 'content' => '<p>Tartalom privacy_policy</p>', 'url' => 'https://example.test/privacy_policy', 'type' => 'privacy_policy'], $documents['privacy_policy']);
        $this->assertSame('required', $documents['terms']['consent']);
        $this->assertSame('<p>Tartalom terms</p>', $documents['terms']['content']);
    }

    public function test_the_acceptance_mode_decides_how_the_terms_are_accepted(): void
    {
        $this->seedDocuments();
        config(['legal-compliance.acceptance_mode' => 'implicit']);

        $this->getJson('/api/v1/legal/pending', $this->bearer($this->euUser()))
            ->assertOk()
            ->assertJsonPath('data.documents.1.type', 'terms')
            ->assertJsonPath('data.documents.1.consent', 'implicit');
    }

    public function test_the_marketing_consent_is_only_offered_to_a_user_who_consented_to_an_older_version(): void
    {
        $this->seedDocuments(terms: false, marketing: true);

        $this->getJson('/api/v1/legal/pending', $this->bearer($this->euUser(['accepted_compliance' => ['privacy_policy' => 3]])))
            ->assertOk()->assertJsonCount(0, 'data.documents');

        $this->getJson('/api/v1/legal/pending', $this->bearer($this->euUser(['accepted_compliance' => ['privacy_policy' => 3, 'marketing_consent' => 1]])))
            ->assertOk()
            ->assertJsonCount(1, 'data.documents')
            ->assertJsonPath('data.documents.0.type', 'marketing_consent')
            ->assertJsonPath('data.documents.0.consent', 'optional');
    }

    public function test_accepting_the_pending_documents_opens_the_legal_gate_and_logs_the_acceptance(): void
    {
        $this->seedDocuments();
        $user = $this->euUser();

        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'legal_acceptance_required');

        $this->postJson('/api/v1/legal/accept', ['terms' => true, 'terms_version' => 3], $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(0, 'data.documents');

        $user->refresh();
        $this->assertSame(3, $user->accepted_compliance['privacy_policy']);
        $this->assertSame(['EU' => 3], $user->accepted_compliance['terms']);
        $this->assertFalse(app(AccessGateService::class)->isLegalAcceptanceRequired($user));

        $this->getJson('/api/v1/legal/history', $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['type' => 'terms', 'version' => 3, 'url' => 'https://example.test/terms'])
            ->assertJsonFragment(['type' => 'privacy_policy', 'version' => 3]);
    }

    public function test_the_terms_must_be_explicitly_accepted_in_checkbox_mode(): void
    {
        $this->seedDocuments();
        $user = $this->euUser();

        $this->postJson('/api/v1/legal/accept', [], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('terms');
        $this->postJson('/api/v1/legal/accept', ['terms' => false, 'terms_version' => 3], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('terms');
        $this->postJson('/api/v1/legal/accept', ['terms' => true, 'terms_version' => 2], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('terms_version');

        $this->assertNull($user->fresh()->accepted_compliance);
    }

    public function test_the_implicit_mode_accepts_the_terms_by_submitting(): void
    {
        $this->seedDocuments();
        config(['legal-compliance.acceptance_mode' => 'implicit']);
        $user = $this->euUser();

        $this->postJson('/api/v1/legal/accept', [], $this->bearer($user))->assertOk()->assertJsonCount(0, 'data.documents');

        $this->assertSame(['EU' => 3], $user->fresh()->accepted_compliance['terms']);
    }

    public function test_the_optional_marketing_consent_is_recorded_only_when_ticked(): void
    {
        $this->seedDocuments(terms: false, marketing: true);
        $user = $this->euUser(['accepted_compliance' => ['privacy_policy' => 3, 'marketing_consent' => 1]]);

        $this->postJson('/api/v1/legal/accept', ['marketing_consent' => true, 'marketing_consent_version' => 3], $this->bearer($user))
            ->assertOk()->assertJsonCount(0, 'data.documents');

        $this->assertSame(3, $user->fresh()->accepted_compliance['marketing_consent']);
    }

    public function test_accepting_without_anything_pending_changes_nothing(): void
    {
        $this->seedDocuments();
        $user = $this->euUser(['accepted_compliance' => ['privacy_policy' => 3, 'terms' => ['EU' => 3]]]);

        $this->postJson('/api/v1/legal/accept', ['terms' => true, 'terms_version' => 3], $this->bearer($user))
            ->assertOk()->assertJsonCount(0, 'data.documents');
        $this->getJson('/api/v1/legal/history', $this->bearer($user))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_legal_endpoints_ignore_the_email_and_profile_gates_but_not_the_suspension(): void
    {
        $this->seedDocuments();
        $unverified = User::factory()->unverified()->withoutProfile()->create(['default_country_code' => 'HU', 'default_region_code' => 'EU', 'temp_region_code' => 'EU']);

        $this->getJson('/api/v1/legal/pending', $this->bearer($unverified))->assertOk();

        $suspended = $this->euUser();
        $suspended->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/v1/legal/pending', $this->bearer($suspended))->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }
}
