<?php

namespace Tests\Feature;

use App\Enums\LegalResetMode;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\LocalEnvironmentResetService;
use App\Support\AdminNav;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * A tényleges törlést (MySQL/DynamoDB/Redis) SOHA nem futtatjuk le: a
 * 'local' környezetre váltás után a Dynamo-modellek a _test utótag nélküli,
 * valódi fejlesztői táblákat céloznák. Ezért a service mockolt, és csak a
 * kontroller/menü viselkedését (környezet-védelem, kijelentkeztetés) fedjük.
 */
class AdminLocalResetControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A 'local' környezetre váltás után az audit a _test utótag nélküli
        // "audit_logs" DynamoDB táblát írná: a fejlesztői gépen a valódi dev
        // adatba, a CI-ben (ahol csak a "_test" táblák vannak) hibával.
        Bus::fake([RecordHybridAuditLogJob::class]);
    }

    private function actAsLocalAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->app['env'] = 'local';
        // A CSRF-ellenőrzést a keretrendszer csak 'testing' környezetben
        // hagyja ki - a 'local'-ra váltás után kézzel kell.
        $this->withoutMiddleware(PreventRequestForgery::class);

        return $admin;
    }

    public function test_it_is_not_found_outside_the_local_environment(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.test.local-reset.index'))->assertNotFound();
        $this->post(route('admin.test.local-reset.reset'))->assertNotFound();
    }

    public function test_it_is_hidden_from_the_admin_nav_outside_the_local_environment(): void
    {
        $routes = fn () => collect(AdminNav::groups()['test']['items'])->pluck('route');

        $this->assertNotContains('admin.test.local-reset.index', $routes());

        $this->app['env'] = 'local';

        $this->assertContains('admin.test.local-reset.index', $routes());
    }

    public function test_only_a_superadmin_can_open_it(): void
    {
        $this->app['env'] = 'local';

        $this->actingAs(User::factory()->create());

        $this->get(route('admin.test.local-reset.index'))->assertForbidden();
    }

    public function test_the_admin_sees_the_reset_page_in_the_local_environment(): void
    {
        $this->actAsLocalAdmin();

        $this->get(route('admin.test.local-reset.index'))
            ->assertOk()
            ->assertSee(__('admin.test_local_reset.button'));
    }

    public function test_it_resets_and_logs_the_admin_out(): void
    {
        $this->actAsLocalAdmin();

        $this->mock(LocalEnvironmentResetService::class, function (MockInterface $mock) {
            $mock->shouldReceive('reset')->once()->with(LegalResetMode::Keep)->andReturn(['MySQL kiürítve.']);
        });

        $this->post(route('admin.test.local-reset.reset'), ['legal_mode' => 'keep'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_it_passes_the_chosen_legal_mode_to_the_service(): void
    {
        $this->actAsLocalAdmin();

        $this->mock(LocalEnvironmentResetService::class, function (MockInterface $mock) {
            $mock->shouldReceive('reset')->once()->with(LegalResetMode::None)->andReturn([]);
        });

        $this->post(route('admin.test.local-reset.reset'), ['legal_mode' => 'none'])->assertRedirect(route('login'));
    }

    public function test_it_rejects_a_missing_or_unknown_legal_mode(): void
    {
        $this->actAsLocalAdmin();

        $this->mock(LocalEnvironmentResetService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('reset');
        });

        $this->post(route('admin.test.local-reset.reset'), ['legal_mode' => 'bogus'])->assertSessionHasErrors('legal_mode');
        $this->post(route('admin.test.local-reset.reset'))->assertSessionHasErrors('legal_mode');
    }

    public function test_legal_tables_are_restored_with_their_original_ids_and_links(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $document = LegalDocument::create(['type' => 'terms', 'legal_region_id' => $region->id, 'version' => 3, 'is_published' => true]);
        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => $country->id,
            'title' => 'ÁSZF',
            'content' => '<p>Szöveg</p>',
            'url' => 'https://bucket.s3.example/terms-v3.html',
        ]);

        $service = app(LocalEnvironmentResetService::class);
        $snapshot = $service->snapshotLegalTables();

        LegalDocumentCountry::query()->delete();
        LegalDocument::query()->delete();
        LegalCountry::query()->delete();
        LegalRegion::query()->delete();

        $this->assertSame(4, $service->restoreLegalTables($snapshot));

        $restored = LegalDocumentCountry::firstOrFail();
        $this->assertSame($document->id, $restored->legal_document_id);
        $this->assertSame($country->id, $restored->legal_country_id);
        $this->assertSame('https://bucket.s3.example/terms-v3.html', $restored->url);
        $this->assertSame(3, LegalDocument::firstOrFail()->version);
    }

    public function test_empty_faq_tables_are_filled_by_the_faq_seeder(): void
    {
        $step = app(LocalEnvironmentResetService::class)->ensureFaqContent();

        $this->assertTrue(FaqCategory::where('key', 'registration')->exists());
        $this->assertSame(__('admin.test_local_reset.step_faq_seeded', ['count' => FaqItem::count()]), $step);
    }

    public function test_existing_faq_content_is_kept_as_it_is(): void
    {
        $category = FaqCategory::create(['key' => 'custom', 'title' => ['hu' => 'Saját', 'en' => 'Custom']]);
        FaqItem::create([
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Kérdés?', 'en' => 'Question?'],
            'answer' => ['hu' => 'Válasz.', 'en' => 'Answer.'],
        ]);

        $step = app(LocalEnvironmentResetService::class)->ensureFaqContent();

        $this->assertSame(['custom'], FaqCategory::pluck('key')->all());
        $this->assertSame(__('admin.test_local_reset.step_faq_kept', ['count' => 1]), $step);
    }

    public function test_it_shows_the_error_and_stays_logged_in_when_the_reset_is_refused(): void
    {
        $admin = $this->actAsLocalAdmin();

        $this->mock(LocalEnvironmentResetService::class, function (MockInterface $mock) {
            $mock->shouldReceive('reset')->once()->andThrow(new RuntimeException('Megtagadva.'));
        });

        $this->post(route('admin.test.local-reset.reset'), ['legal_mode' => 'keep'])
            ->assertRedirect(route('admin.test.local-reset.index'))
            ->assertSessionHas('error', 'Megtagadva.');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_service_refuses_to_run_outside_the_local_environment(): void
    {
        $this->expectException(RuntimeException::class);

        app(LocalEnvironmentResetService::class)->reset();
    }

    public function test_the_service_refuses_to_reset_without_an_initial_admin_email_before_deleting_anything(): void
    {
        $this->app['env'] = 'local';
        config(['auth.initial_admin.email' => null]);
        $user = User::factory()->create();

        try {
            app(LocalEnvironmentResetService::class)->reset();
            $this->fail('A reset nem futhatott volna le.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('INITIAL_ADMIN_EMAIL', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
