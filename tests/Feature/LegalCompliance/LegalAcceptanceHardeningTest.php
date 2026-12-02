<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\LegalComplianceService;
use App\Services\LegalDocumentPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * A jogi elfogadás átvizsgálásának javításai: tartós költözés, ismeretlen
 * ország, a marketing-megújítás elutasítása, a kapu alóli jog-kivételek,
 * a hiányos lefedettség és a kisebb védelmek.
 */
class LegalAcceptanceHardeningTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    private LegalRegion $europe;

    private LegalRegion $americas;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legal-compliance.trust_country_header' => true, 'legal-compliance.test_country_code' => 'HU', 'legal-compliance.acceptance_mode' => 'checkboxes']);
        Storage::fake('s3');
        Storage::fake('s3_exports');
    }

    /**
     * EU (HU, DE) és US (US) régió, minden országra publikált dokumentumokkal;
     * a CA ismert ország, de szöveg nélkül.
     */
    private function seedCovered(): void
    {
        $this->europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $this->americas = LegalRegion::create(['name' => 'Americas', 'code' => 'US']);
        $hungary = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $germany = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Germany', 'code' => 'DE', 'default_locale' => 'de']);
        $usa = LegalCountry::create(['legal_region_id' => $this->americas->id, 'name' => 'United States', 'code' => 'US', 'default_locale' => 'en']);

        LegalCountry::create(['legal_region_id' => $this->americas->id, 'name' => 'Canada', 'code' => 'CA', 'default_locale' => 'en']);

        $this->publish('privacy_policy', 1, null, [$hungary, $germany, $usa]);
        $this->publish('terms', 1, $this->europe, [$hungary, $germany]);
        $this->publish('terms', 1, $this->americas, [$usa]);
    }

    /**
     * @param  array<int, LegalCountry>  $countries
     */
    private function publish(string $type, int $version, ?LegalRegion $region, array $countries): LegalDocument
    {
        $document = LegalDocument::create(['type' => $type, 'legal_region_id' => $region?->id, 'version' => $version, 'is_published' => true]);

        foreach ($countries as $country) {
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => $country->id,
                'title' => "{$type} v{$version}",
                'content' => "{$type} v{$version}",
                'url' => "https://example.test/{$type}/{$version}/{$country->code}",
            ]);
        }

        LegalDocument::flushLatestVersionsCache();

        return $document;
    }

    private function hungarianUser(array $attributes = []): User
    {
        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'temp_region_code' => 'EU',
            'accepted_compliance' => ['privacy_policy' => 1, 'terms' => ['EU' => 1]],
            ...$attributes,
        ]);
    }

    public function test_a_permanent_move_changes_the_country_too_so_the_new_regions_terms_are_requested(): void
    {
        $this->seedCovered();
        $user = $this->hungarianUser();

        $this->actingAs($user)->withHeaders(['X-Country-Code' => 'US'])
            ->post('/compliance/region', ['locationType' => 'default'])
            ->assertRedirect(route('legal-compliance::checkpoint'));

        $user->refresh();
        $this->assertSame('US', $user->default_country_code);
        $this->assertSame('US', $user->default_region_code);
        $this->assertSame(['US' => 0], $user->accepted_compliance['terms']);

        // Az amerikai ÁSZF-et most kéri a checkpoint (a régi, magyar ország szövege nem tartalmazza).
        $this->actingAs($user)->withHeaders(['X-Country-Code' => 'US'])
            ->get('/account/blocked-users')->assertRedirect(route('legal-compliance::checkpoint'));
    }

    public function test_a_country_without_texts_cannot_become_the_permanent_location(): void
    {
        $this->seedCovered();
        $user = $this->hungarianUser();

        $this->actingAs($user)->withHeaders(['X-Country-Code' => 'CA'])
            ->post('/compliance/region', ['locationType' => 'default'])
            ->assertRedirect(route('legal-compliance::region.check'));

        $this->assertSame('HU', $user->fresh()->default_country_code);
        $this->assertSame('EU', $user->fresh()->default_region_code);
    }

    public function test_declining_a_marketing_renewal_withdraws_the_earlier_consent_and_logs_it(): void
    {
        $this->seedCovered();
        $hungary = LegalCountry::where('code', 'HU')->first();
        $this->publish('marketing_consent', 1, null, [$hungary]);
        $this->publish('marketing_consent', 2, null, [$hungary]);
        $user = $this->hungarianUser(['accepted_compliance' => ['privacy_policy' => 1, 'terms' => ['EU' => 1], 'marketing_consent' => 1]]);

        $this->actingAs($user)->get('/account/blocked-users')->assertRedirect(route('legal-compliance::checkpoint'));

        $this->actingAs($user)->post('/compliance/accept', [])->assertRedirect(route('home'));

        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $user->id,
            'type' => 'marketing_consent_withdrawal',
            'version' => 1,
            'legal_document_id' => LegalDocument::where('type', 'marketing_consent')->where('version', 1)->value('id'),
        ]);
        // A checkpoint ezután nem jön elő újra.
        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    public function test_an_empty_marketing_consent_value_is_not_a_consent(): void
    {
        $this->seedCovered();
        $this->publish('marketing_consent', 1, null, [LegalCountry::where('code', 'HU')->first()]);
        $user = $this->hungarianUser();

        $this->actingAs($user)->post('/compliance/accept', ['marketing_consent' => ''])->assertRedirect(route('home'));

        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
        $this->assertDatabaseMissing('legal_acceptances', ['user_id' => $user->id, 'type' => 'marketing_consent']);
    }

    public function test_the_rights_routes_stay_reachable_while_an_acceptance_is_pending(): void
    {
        $this->seedCovered();
        $this->publish('privacy_policy', 2, null, LegalCountry::all()->all());
        $user = $this->hungarianUser();
        $checkpoint = route('legal-compliance::checkpoint');

        $this->actingAs($user)->get('/account/blocked-users')->assertRedirect($checkpoint);
        $this->actingAs($user)->patch('/account/location-sharing')->assertRedirect($checkpoint);

        $this->actingAs($user)->get('/account')->assertOk();
        $this->actingAs($user)->get('/subscription')->assertOk();

        foreach ([
            $this->actingAs($user)->get('/subscription/withdrawal'),
            $this->actingAs($user)->post('/account/export'),
            $this->actingAs($user)->get('/account/export/download'),
            $this->actingAs($user)->delete('/account/marketing-consent'),
            $this->actingAs($user)->post('/subscription/cancel'),
            $this->actingAs($user)->post('/subscription/withdrawal'),
            $this->actingAs($user)->delete('/account'),
        ] as $response) {
            $this->assertNotSame($checkpoint, $response->headers->get('Location'));
        }
    }

    public function test_the_checkpoint_page_links_the_rights_pages(): void
    {
        $this->seedCovered();
        $this->publish('privacy_policy', 2, null, LegalCountry::all()->all());

        $this->actingAs($this->hungarianUser())->get('/compliance/checkpoint')
            ->assertOk()
            ->assertSee(route('account.edit'), false)
            ->assertSee(route('subscription.index'), false);
    }

    public function test_the_api_rights_endpoints_pass_the_legal_gates_but_the_rest_do_not(): void
    {
        $this->seedCovered();
        $this->publish('privacy_policy', 2, null, LegalCountry::all()->all());
        $user = $this->hungarianUser();
        $headers = ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];

        $this->getJson('/api/v1/account', $headers)->assertForbidden()->assertJsonPath('error', 'legal_acceptance_required');
        $this->postJson('/api/v1/account/export', [], $headers)->assertStatus(202);
        $this->getJson('/api/v1/account/export', $headers)->assertOk();
        $this->getJson('/api/v1/account/export/download', $headers)->assertOk();
        $this->deleteJson('/api/v1/account/marketing-consent', [], $headers)->assertSuccessful();
        // A törlés a friss megerősítésen áll meg, nem a jogi kapun.
        $this->assertNotSame('legal_acceptance_required', $this->deleteJson('/api/v1/account', [], $headers)->json('error'));
    }

    public function test_publishing_with_missing_country_texts_is_refused(): void
    {
        $this->seedCovered();
        $document = LegalDocument::create(['type' => 'terms', 'legal_region_id' => $this->europe->id, 'version' => 2, 'is_published' => false]);
        LegalDocumentCountry::create(['legal_document_id' => $document->id, 'legal_country_id' => LegalCountry::where('code', 'HU')->value('id'), 'title' => 'ÁSZF', 'content' => '<p>Szöveg</p>']);

        try {
            app(LegalDocumentPublisher::class)->publish($document->id);
            $this->fail('A hiányos lefedettségű dokumentum nem publikálható.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DE', $e->getMessage());
            $this->assertStringNotContainsString('HU', $e->getMessage());
        }

        $this->assertSame(0, $document->fresh()->is_published);
        Storage::disk('s3')->assertMissing('legal-documents/terms_HU_v2.html');
    }

    public function test_a_global_document_must_cover_every_country_and_a_blank_text_does_not_count(): void
    {
        $this->seedCovered();
        $document = LegalDocument::create(['type' => 'privacy_policy', 'legal_region_id' => null, 'version' => 2, 'is_published' => false]);

        foreach (LegalCountry::all() as $country) {
            LegalDocumentCountry::create(['legal_document_id' => $document->id, 'legal_country_id' => $country->id, 'title' => 'T', 'content' => $country->code === 'CA' ? '<p> </p>' : '<p>Szöveg</p>']);
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/CA/');

        app(LegalDocumentPublisher::class)->publish($document->id);
    }

    public function test_registration_is_refused_from_a_country_without_texts(): void
    {
        $this->seedCovered();
        $service = app(LegalComplianceService::class);

        $this->assertSame(['privacy_policy', 'terms'], $service->uncoveredDocumentTypes('CA'));
        $this->assertSame([], $service->uncoveredDocumentTypes('HU'));

        $validator = Validator::make(['country_code' => 'CA'], ['country_code' => ['required', 'exists:legal_countries,code', $service->countryCoverageRule()]]);
        $this->assertTrue($validator->fails());
        $this->assertSame(__('legal-compliance.country_not_covered'), $validator->errors()->first('country_code'));
        $this->assertTrue(Validator::make(['country_code' => 'HU'], ['country_code' => [$service->countryCoverageRule()]])->passes());
    }

    public function test_an_unknown_country_code_creates_no_cache_key_and_a_lowercase_one_is_normalized(): void
    {
        $this->seedCovered();
        $service = app(LegalComplianceService::class);
        $key = config('legal-compliance.cache_keys.published_document_version');

        request()->merge(['country_code' => 'zz']);
        $this->assertSame('HU', $service->getSelectedCountry());
        $this->assertSame([], $service->getPublishedDocuments('zz'));
        $this->assertFalse(Cache::has($key.':zz'));
        $this->assertFalse(Cache::has($key.':ZZ'));

        request()->merge(['country_code' => 'de']);
        $this->assertSame('DE', $service->getSelectedCountry());
        $service->getPublishedDocuments('de');
        $this->assertTrue(Cache::has($key.':DE'));
        $this->assertFalse(Cache::has($key.':de'));
    }

    public function test_a_very_long_user_agent_is_truncated_in_the_acceptance_log(): void
    {
        $this->seedCovered();
        $this->publish('marketing_consent', 1, null, [LegalCountry::where('code', 'HU')->first()]);
        $user = $this->hungarianUser();

        $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 '.str_repeat('FBAV/', 120))
            ->post(route('account.marketing-consent.store'))->assertRedirect();

        $this->assertSame(255, mb_strlen((string) \DB::table('legal_acceptances')->where('user_id', $user->id)->where('type', 'marketing_consent')->value('user_agent')));
    }

    public function test_a_double_submission_logs_the_acceptance_once(): void
    {
        $this->seedCovered();
        $user = $this->hungarianUser(['accepted_compliance' => null]);
        $stale = User::find($user->id);
        $service = app(LegalComplianceService::class);
        $state = $service->getComplianceCheckpointState($user);

        $service->recordCheckpointAcceptance($user, $state['published'], $state['userCompliance'], $state['required'], termsChecked: true, marketingChecked: false);
        $service->recordCheckpointAcceptance($stale, $state['published'], $state['userCompliance'], $state['required'], termsChecked: true, marketingChecked: false);

        $this->assertSame(1, \DB::table('legal_acceptances')->where('user_id', $user->id)->where('type', 'terms')->count());
        $this->assertSame(1, \DB::table('legal_acceptances')->where('user_id', $user->id)->where('type', 'privacy_policy')->count());
    }

    public function test_region_codes_longer_than_two_characters_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create(['default_region_code' => 'EU']))
            ->post(route('legal-compliance.admin::regions.store'), ['name' => 'Latin America', 'code' => 'LATAM'])
            ->assertSessionHasErrors('code');
    }

    private function adminUser(): User
    {
        return User::factory()->admin()->create(['default_country_code' => 'HU', 'default_region_code' => 'EU', 'temp_region_code' => 'EU', 'accepted_compliance' => ['privacy_policy' => 1, 'terms' => ['EU' => 1]]]);
    }

    /**
     * @return array<string, LegalCountry> az új, német nyelvű osztrák és svájci ország (EU régió)
     */
    private function addGermanSpeakingCountries(): array
    {
        $austria = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Austria', 'code' => 'AT', 'default_locale' => 'de']);
        $switzerland = LegalCountry::create(['legal_region_id' => $this->europe->id, 'name' => 'Switzerland', 'code' => 'CH', 'default_locale' => 'de']);
        LegalCountry::forgetRegionsForCountries();

        return ['AT' => $austria, 'CH' => $switzerland];
    }

    public function test_the_text_of_a_new_country_can_be_added_to_the_published_version_without_a_new_version(): void
    {
        $this->seedCovered();
        $new = $this->addGermanSpeakingCountries();
        $privacy = LegalDocument::where('type', 'privacy_policy')->first();
        $terms = LegalDocument::where('type', 'terms')->where('legal_region_id', $this->europe->id)->first();
        $service = app(LegalComplianceService::class);
        $this->assertSame(['privacy_policy', 'terms'], $service->uncoveredDocumentTypes('AT'));
        $user = $this->hungarianUser();

        foreach ([$privacy, $terms] as $document) {
            // Csak az osztrák ország szövegét küldjük be: a svájci azonos nyelvű, ezért bemásolódik.
            $this->actingAs($this->adminUser())
                ->post(route('legal-compliance.admin::documents.country-texts.store', $document->id), ['countries' => [$new['AT']->id => ['title' => 'Titel', 'content' => '<p>Deutscher Text</p>']]])
                ->assertSessionHas('success', __('legal-compliance.admin.country_texts_added', ['countries' => 'AT, CH']));
        }

        $this->assertSame([], $service->uncoveredDocumentTypes('AT'));
        $this->assertSame([], $service->uncoveredDocumentTypes('CH'));
        $this->assertSame(1, $service->getPublishedDocuments('CH')['terms']['EU']['version']);
        $this->assertSame(1, LegalDocument::where('type', 'privacy_policy')->count());
        Storage::disk('s3')->assertExists('legal-documents/terms_AT_v1.html');
        Storage::disk('s3')->assertExists('legal-documents/terms_CH_v1.html');
        $this->assertNotNull(LegalDocumentCountry::where('legal_document_id', $terms->id)->where('legal_country_id', $new['CH']->id)->value('url'));

        // A meglévő user nem kér újra-elfogadást.
        $this->actingAs($user)->get('/account/blocked-users')->assertOk();
    }

    public function test_texts_cannot_be_added_to_an_older_version_or_to_a_country_that_already_has_one(): void
    {
        $this->seedCovered();
        $new = $this->addGermanSpeakingCountries();
        $old = LegalDocument::where('type', 'privacy_policy')->first();
        $this->publish('privacy_policy', 2, null, [LegalCountry::where('code', 'HU')->first()]);
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('legal-compliance.admin::documents.country-texts.store', $old->id), ['countries' => [$new['AT']->id => ['title' => 'T', 'content' => '<p>x</p>']]])
            ->assertSessionHas('error', __('legal-compliance.admin.country_texts_not_latest'));

        $latest = LegalDocument::where('type', 'terms')->where('legal_region_id', $this->europe->id)->first();
        $hungary = LegalCountry::where('code', 'HU')->first();
        $this->actingAs($admin)
            ->post(route('legal-compliance.admin::documents.country-texts.store', $latest->id), ['countries' => [$hungary->id => ['title' => 'Felülírás', 'content' => '<p>x</p>']]])
            ->assertSessionHas('error', __('legal-compliance.admin.country_texts_nothing_missing'));

        $this->assertSame('terms v1', LegalDocumentCountry::where('legal_document_id', $latest->id)->where('legal_country_id', $hungary->id)->value('title'));
        $this->assertSame(0, LegalDocumentCountry::where('legal_country_id', $new['AT']->id)->count());
    }

    public function test_the_admin_page_offers_the_missing_country_form(): void
    {
        $this->seedCovered();
        $this->addGermanSpeakingCountries();

        $this->actingAs($this->adminUser())
            ->get(route('legal-compliance.admin::documents.index.types', ['type' => 'privacy_policy']))
            ->assertOk()
            ->assertSee(__('legal-compliance.add_country_texts_submit'));
    }
}
