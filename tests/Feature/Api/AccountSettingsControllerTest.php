<?php

namespace Tests\Feature\Api;

use App\Enums\AccountExportStatus;
use App\Jobs\GenerateAccountExportJob;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\AccountExport;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/account, POST|GET /account/export (+ /download), PATCH /account/location-sharing,
 * POST|DELETE /account/marketing-consent: a webes AccountController megfelelői.
 */
class AccountSettingsControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3_exports');
        config(['legal-compliance.trust_country_header' => false, 'legal-compliance.test_country_code' => 'HU']);

        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
    }

    private function euUser(array $attributes = []): User
    {
        return User::factory()->create(['default_country_code' => 'HU', 'default_region_code' => 'EU', 'temp_region_code' => 'EU', ...$attributes]);
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function publishMarketingConsent(int $version = 1): void
    {
        $country = LegalCountry::where('code', 'HU')->first();
        $document = LegalDocument::create(['type' => 'marketing_consent', 'legal_region_id' => null, 'version' => $version, 'is_published' => true]);
        LegalDocumentCountry::create(['legal_document_id' => $document->id, 'legal_country_id' => $country->id, 'title' => 'Marketing', 'content' => 'Marketing', 'url' => 'https://example.test/marketing']);
        LegalDocument::flushLatestVersionsCache();
    }

    public function test_every_endpoint_requires_a_token(): void
    {
        $this->getJson('/api/v1/account')->assertUnauthorized();
        $this->postJson('/api/v1/account/export')->assertUnauthorized();
        $this->getJson('/api/v1/account/export')->assertUnauthorized();
        $this->getJson('/api/v1/account/export/download')->assertUnauthorized();
        $this->patchJson('/api/v1/account/location-sharing', ['enabled' => false])->assertUnauthorized();
        $this->postJson('/api/v1/account/marketing-consent')->assertUnauthorized();
        $this->deleteJson('/api/v1/account/marketing-consent')->assertUnauthorized();
    }

    public function test_the_account_data_shows_the_sign_in_methods_and_the_consent_state(): void
    {
        $this->publishMarketingConsent();
        $user = $this->euUser(['locale' => 'de', 'pending_email' => 'uj@example.com', 'accepted_compliance' => ['marketing_consent' => 1]]);
        $user->setVerifiedPhone('+36301234567');
        $user->save();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => User::factory()->create()->id]);

        $response = $this->getJson('/api/v1/account', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.pending_email', 'uj@example.com')
            ->assertJsonPath('data.locale', 'de')
            ->assertJsonPath('data.sign_in_methods.password', true)
            ->assertJsonPath('data.sign_in_methods.social_accounts', 1)
            ->assertJsonPath('data.marketing_consent.granted', true)
            ->assertJsonPath('data.marketing_consent.version', 1)
            ->assertJsonPath('data.marketing_consent.available', true)
            ->assertJsonPath('data.blocked_users_count', 1);

        $this->assertNotNull($response->json('data.email_verified_at'));
        $this->assertNotSame('+36301234567', $response->json('data.sign_in_methods.phone'));
        $this->assertStringContainsString('67', $response->json('data.sign_in_methods.phone'));
        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    public function test_the_account_data_is_available_with_an_incomplete_profile_and_unverified_email(): void
    {
        $user = User::factory()->unverified()->withoutProfile()->create(['default_country_code' => 'HU', 'default_region_code' => 'EU', 'temp_region_code' => 'EU']);

        $this->getJson('/api/v1/account', $this->bearer($user))->assertOk()->assertJsonPath('data.email_verified_at', null);
    }

    public function test_requesting_the_export_answers_202_with_the_export_resource_and_queues_the_job(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = $this->euUser();

        $this->postJson('/api/v1/account/export', [], $this->bearer($user))
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.completed_at', null)
            ->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('data.size_bytes', null)
            ->assertJsonPath('data.download_url', null)
            ->assertJsonStructure(['data' => ['status', 'requested_at', 'completed_at', 'expires_at', 'size_bytes', 'download_url']]);

        Bus::assertDispatched(GenerateAccountExportJob::class, fn (GenerateAccountExportJob $job): bool => $job->userId === $user->id);
        $this->assertCount(1, Bus::dispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_export_requested' && $job->context['source'] === 'api:api.v1.account.export.store'));

        // Már függő exportnál nem indul újabb job, a válasz ugyanaz.
        $this->postJson('/api/v1/account/export', [], $this->bearer($user))->assertStatus(202)->assertJsonPath('data.status', 'pending');
        Bus::assertDispatchedTimes(GenerateAccountExportJob::class, 1);
    }

    public function test_the_export_status_is_404_until_one_is_requested_and_then_shows_the_state(): void
    {
        Notification::fake();
        $user = $this->euUser();

        $this->getJson('/api/v1/account/export', $this->bearer($user))->assertNotFound()->assertJsonPath('error', 'not_found');

        // A tesztekben a sync queue a jobot azonnal lefuttatja.
        $this->postJson('/api/v1/account/export', [], $this->bearer($user))->assertStatus(202);

        $this->getJson('/api/v1/account/export', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.download_url', route('api.v1.account.export.download'))
            ->assertJsonPath('data.size_bytes', AccountExport::find($user->id)->size_bytes);
    }

    public function test_the_ready_export_is_downloaded_as_a_json_attachment_by_its_owner_only(): void
    {
        Notification::fake();
        Bus::fake([RecordHybridAuditLogJob::class]);
        $user = $this->euUser();
        $this->postJson('/api/v1/account/export', [], $this->bearer($user))->assertStatus(202);

        $response = $this->get('/api/v1/account/export/download', $this->bearer($user) + ['Accept' => 'application/json'])->assertOk();

        $this->assertStringStartsWith('attachment; filename=', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString($user->email, $response->streamedContent());
        $this->assertCount(1, Bus::dispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_exported'));

        $this->getJson('/api/v1/account/export/download', $this->bearer($this->euUser()))->assertNotFound();
    }

    public function test_the_download_is_404_while_the_export_is_not_ready_or_after_it_expired(): void
    {
        $user = $this->euUser();
        $export = AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);

        $this->getJson('/api/v1/account/export/download', $this->bearer($user))->assertNotFound();

        Storage::disk('s3_exports')->put('account-exports/x.json', '{}');
        $export->forceFill(['status' => AccountExportStatus::Ready, 'path' => 'account-exports/x.json', 'size_bytes' => 2, 'expires_at' => now()->subMinute()])->save();
        $this->getJson('/api/v1/account/export/download', $this->bearer($user))->assertNotFound();
        $this->getJson('/api/v1/account/export', $this->bearer($user))->assertOk()->assertJsonPath('data.download_url', null);
    }

    public function test_the_export_request_is_throttled_to_three_per_hour(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = $this->euUser();

        foreach (range(1, 3) as $ignored) {
            $this->postJson('/api/v1/account/export', [], $this->bearer($user))->assertStatus(202);
        }

        $this->postJson('/api/v1/account/export', [], $this->bearer($user))->assertTooManyRequests();
    }

    public function test_turning_location_sharing_off_deletes_the_stored_position(): void
    {
        Artisan::call('locations:create-table');
        $user = $this->euUser();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        $this->assertTrue(UserLocation::where('user_id', $user->id)->exists());

        $this->patchJson('/api/v1/account/location-sharing', ['enabled' => true], $this->bearer($user))
            ->assertOk()->assertJsonPath('data.enabled', true);
        $this->assertTrue(UserLocation::where('user_id', $user->id)->exists());

        $this->patchJson('/api/v1/account/location-sharing', ['enabled' => false], $this->bearer($user))
            ->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertFalse(UserLocation::where('user_id', $user->id)->exists());

        UserLocation::query()->delete();
    }

    public function test_the_location_sharing_flag_is_required(): void
    {
        $this->patchJson('/api/v1/account/location-sharing', [], $this->bearer($this->euUser()))
            ->assertUnprocessable()->assertJsonValidationErrors('enabled');
    }

    public function test_the_marketing_consent_can_be_granted_and_withdrawn(): void
    {
        $this->publishMarketingConsent(version: 2);
        $user = $this->euUser();

        $this->postJson('/api/v1/account/marketing-consent', [], $this->bearer($user))->assertNoContent();
        $this->assertSame(2, $user->fresh()->accepted_compliance['marketing_consent']);

        $this->getJson('/api/v1/account', $this->bearer($user))->assertJsonPath('data.marketing_consent.granted', true);

        $this->deleteJson('/api/v1/account/marketing-consent', [], $this->bearer($user))->assertNoContent();
        $this->assertArrayNotHasKey('marketing_consent', $user->fresh()->accepted_compliance);
        // Idempotens: hozzájárulás nélkül is 204.
        $this->deleteJson('/api/v1/account/marketing-consent', [], $this->bearer($user))->assertNoContent();
    }

    public function test_granting_the_marketing_consent_without_a_published_document_is_a_conflict(): void
    {
        $user = $this->euUser();

        $this->postJson('/api/v1/account/marketing-consent', [], $this->bearer($user))
            ->assertStatus(409)
            ->assertJsonPath('error', 'marketing_consent_unavailable');
    }

    public function test_a_suspended_user_is_locked_out_of_the_account_endpoints(): void
    {
        $user = $this->euUser();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/v1/account', $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }
}
