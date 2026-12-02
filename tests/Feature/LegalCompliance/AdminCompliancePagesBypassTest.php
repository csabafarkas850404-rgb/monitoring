<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCompliancePagesBypassTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_compliance_pages_skip_the_region_check(): void
    {
        $admin = $this->adminOutsideTheRequestRegion();

        $this->actingAs($admin)->get(route('legal-compliance.admin::documents.index.types', 'terms'))->assertOk();
        $this->actingAs($admin)->get(route('legal-compliance.admin::countries.index'))->assertOk();
    }

    public function test_the_document_page_links_to_every_other_document_type(): void
    {
        $response = $this->actingAs($this->adminOutsideTheRequestRegion())
            ->get(route('legal-compliance.admin::documents.index.types', 'terms'))
            ->assertOk();

        foreach (config('legal-compliance.document_types') as $documentType) {
            $response->assertSee(route('legal-compliance.admin::documents.index.types', ['type' => $documentType]), false);
        }
    }

    public function test_other_admin_pages_still_run_the_region_check(): void
    {
        $admin = $this->adminOutsideTheRequestRegion();

        $this->actingAs($admin)->get(route('admin.guides.first-steps'))
            ->assertRedirect(route('legal-compliance::region.check'));
    }

    /**
     * A kérés országa (config('legal-compliance.test_country_code'), HU) az
     * EU régióhoz tartozik, az adminnak viszont nincs régiója - ilyenkor az
     * EnsureLegalCompliance a region.check oldalra irányítana.
     */
    private function adminOutsideTheRequestRegion(): User
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);

        return User::factory()->admin()->create(['default_region_code' => null]);
    }
}
