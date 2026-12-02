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
 * A jogi kapu: új (vagy még el nem fogadott) adatkezelési tájékoztató,
 * illetve a user régiójának új ÁSZF-je esetén minden oldal a checkpointra
 * irányít, amíg el nem fogadja.
 */
class EnsureLegalComplianceTest extends TestCase
{
    use RefreshDatabase;

    private LegalCountry $hungary;

    private LegalRegion $europe;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legal-compliance.trust_country_header' => false, 'legal-compliance.test_country_code' => 'HU']);
    }

    private function seedRegions(): void
    {
        $this->europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $this->hungary = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
    }

    private function publish(string $type, int $version, ?LegalRegion $region = null, ?LegalCountry $country = null): void
    {
        $document = LegalDocument::create([
            'type' => $type,
            'legal_region_id' => $region?->id,
            'version' => $version,
            'is_published' => true,
        ]);

        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => ($country ?? $this->hungary)->id,
            'title' => "{$type} v{$version}",
            'content' => "{$type} v{$version}",
            'url' => "https://example.test/{$type}/{$version}",
        ]);
    }

    private function hungarianUser(?array $acceptedCompliance): User
    {
        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'EU',
            'accepted_compliance' => $acceptedCompliance,
        ]);
    }

    public function test_a_user_who_never_accepted_the_privacy_policy_is_sent_to_the_checkpoint(): void
    {
        $this->seedRegions();
        $this->publish('privacy_policy', 1);
        $user = $this->hungarianUser(null);

        $this->actingAs($user)->get('/account/blocked-users')->assertRedirect(route('legal-compliance::checkpoint'));
    }

    public function test_a_new_privacy_policy_version_sends_the_user_back_to_the_checkpoint(): void
    {
        $this->seedRegions();
        $this->publish('privacy_policy', 2);
        $user = $this->hungarianUser(['privacy_policy' => 1]);

        $this->actingAs($user)->get('/account/blocked-users')->assertRedirect(route('legal-compliance::checkpoint'));
    }

    public function test_a_new_terms_version_of_the_users_region_sends_them_to_the_checkpoint(): void
    {
        $this->seedRegions();
        $this->publish('privacy_policy', 1);
        $this->publish('terms', 2, $this->europe);
        $user = $this->hungarianUser(['privacy_policy' => 1, 'terms' => ['EU' => 1]]);

        $this->actingAs($user)->get('/account/blocked-users')->assertRedirect(route('legal-compliance::checkpoint'));
    }

    public function test_new_terms_of_another_region_do_not_stop_the_user(): void
    {
        $this->seedRegions();
        $usa = LegalRegion::create(['name' => 'United States', 'code' => 'US']);
        $unitedStates = LegalCountry::create(['legal_region_id' => $usa->id, 'name' => 'United States', 'code' => 'US', 'default_locale' => 'en']);
        $this->publish('privacy_policy', 1);
        $this->publish('terms', 1, $this->europe);
        $this->publish('terms', 3, $usa, $unitedStates);
        $user = $this->hungarianUser(['privacy_policy' => 1, 'terms' => ['EU' => 1]]);

        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    public function test_a_user_who_accepted_the_current_versions_is_let_through(): void
    {
        $this->seedRegions();
        $this->publish('privacy_policy', 2);
        $this->publish('terms', 1, $this->europe);
        $user = $this->hungarianUser(['privacy_policy' => 2, 'terms' => ['EU' => 1]]);

        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    /**
     * A checkpoint csak a user országában is elérhető (ott URL-lel bíró)
     * dokumentumokat kéri - a kapu sem kérhet mást. Korábban a kapu az
     * ország nélküli listából döntött: egy új ország felvételekor, amíg az
     * ottani fordítás hiányzott, a kapu a checkpointra, a checkpoint pedig
     * (nem lévén mit elfogadni) vissza a kezdőoldalra irányított - végtelen
     * átirányítási kör.
     */
    public function test_a_document_not_yet_available_in_the_users_country_does_not_send_them_into_a_redirect_loop(): void
    {
        $this->seedRegions();
        $germany = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Germany', 'code' => 'DE', 'default_locale' => 'de']);
        $this->publish('privacy_policy', 1);
        $this->publish('privacy_policy', 2, country: $germany);
        $user = $this->hungarianUser(['privacy_policy' => 1]);

        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
        $this->actingAs($user)->get('/compliance/checkpoint')->assertRedirect(route('home'));
    }
}
