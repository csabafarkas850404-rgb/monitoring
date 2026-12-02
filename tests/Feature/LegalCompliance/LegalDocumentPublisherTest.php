<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\LegalDocumentPublisher;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LegalDocumentPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishes_one_html_file_per_country_and_stores_its_url(): void
    {
        Storage::fake('s3', ['visibility' => 'private']);
        $document = $this->draftTerms();

        app(LegalDocumentPublisher::class)->publish($document->id);

        Storage::disk('s3')->assertExists('legal-documents/terms_HU_v2.html');
        Storage::disk('s3')->assertExists('legal-documents/terms_DE_v2.html');
        $this->assertStringContainsString('<p>Magyar ÁSZF szöveg</p>', Storage::disk('s3')->get('legal-documents/terms_HU_v2.html'));
        $this->assertStringContainsString('AGB', Storage::disk('s3')->get('legal-documents/terms_DE_v2.html'));
        $this->assertSame('public', Storage::disk('s3')->getVisibility('legal-documents/terms_HU_v2.html'));
        $this->assertSame(1, $document->fresh()->is_published);
        $this->assertSame(
            Storage::disk('s3')->url('legal-documents/terms_HU_v2.html'),
            $document->countries()->whereHas('country', fn ($q) => $q->where('code', 'HU'))->value('url'),
        );
    }

    public function test_behind_the_public_cdn_the_files_are_uploaded_without_a_public_acl_and_linked_through_the_cdn(): void
    {
        config(['filesystems.public_cdn_url' => 'https://cdn.example.test']);
        Storage::fake('s3', ['visibility' => 'private', 'url' => 'https://cdn.example.test']);
        $document = $this->draftTerms();

        app(LegalDocumentPublisher::class)->publish($document->id);

        $this->assertSame('private', Storage::disk('s3')->getVisibility('legal-documents/terms_HU_v2.html'));
        $this->assertSame('private', Storage::disk('s3')->getVisibility(Storage::disk('s3')->files('legal-documents/assets')[0]));
        $this->assertSame(
            'https://cdn.example.test/legal-documents/terms_HU_v2.html',
            $document->countries()->whereHas('country', fn ($q) => $q->where('code', 'HU'))->value('url'),
        );
    }

    public function test_the_published_html_is_styled_by_a_public_copy_of_the_site_stylesheet(): void
    {
        Storage::fake('s3', ['visibility' => 'private']);
        $document = $this->draftTerms();

        app(LegalDocumentPublisher::class)->publish($document->id);

        $stylesheets = Storage::disk('s3')->files('legal-documents/assets');
        $this->assertCount(1, $stylesheets);
        $this->assertSame('public', Storage::disk('s3')->getVisibility($stylesheets[0]));
        $this->assertStringContainsString('.card', Storage::disk('s3')->get($stylesheets[0]));
        $html = Storage::disk('s3')->get('legal-documents/terms_HU_v2.html');
        $this->assertStringContainsString('<html lang="hu"', $html);
        $this->assertStringContainsString('href="assets/'.basename($stylesheets[0]).'"', $html);
        $this->assertStringContainsString('<div class="card-body"><p>Magyar ÁSZF szöveg</p></div>', $html);
    }

    public function test_the_new_version_is_visible_immediately_despite_the_cached_versions(): void
    {
        Storage::fake('s3');
        $document = $this->draftTerms();
        $this->assertSame([], LegalDocument::getLatestVersions());

        app(LegalDocumentPublisher::class)->publish($document->id);

        $this->assertSame([2], array_column(LegalDocument::getLatestVersions(), 'max_version'));
    }

    public function test_a_failed_upload_leaves_the_document_unpublished(): void
    {
        $disk = $this->mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::shouldReceive('disk')->with('s3')->andReturn($disk);
        $document = $this->draftTerms();

        $this->expectException(RuntimeException::class);

        try {
            app(LegalDocumentPublisher::class)->publish($document->id);
        } finally {
            $this->assertSame(0, $document->fresh()->is_published);
        }
    }

    public function test_an_admin_publishes_a_document_from_the_admin_page(): void
    {
        Storage::fake('s3');
        $document = $this->draftTerms();
        $admin = User::factory()->admin()->create(['default_region_code' => 'EU']);

        $this->actingAs($admin)
            ->post(route('legal-compliance.admin::documents.publish', $document->id))
            ->assertSessionHas('success', __('legal-compliance.admin.document_published'));

        $this->assertSame(1, $document->fresh()->is_published);
    }

    private function draftTerms(): LegalDocument
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $hungary = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $germany = LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Germany', 'code' => 'DE', 'default_locale' => 'de']);
        $document = LegalDocument::create(['type' => 'terms', 'legal_region_id' => $europe->id, 'version' => 2, 'is_published' => false]);
        LegalDocumentCountry::create(['legal_document_id' => $document->id, 'legal_country_id' => $hungary->id, 'title' => 'ÁSZF', 'content' => '<p>Magyar ÁSZF szöveg</p>']);
        LegalDocumentCountry::create(['legal_document_id' => $document->id, 'legal_country_id' => $germany->id, 'title' => 'AGB', 'content' => '<p>Deutscher AGB-Text</p>']);

        return $document;
    }
}
