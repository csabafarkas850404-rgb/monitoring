<?php

namespace Tests\Feature\Api;

use App\Enums\AccessGate;
use App\Http\Middleware\EnsureApiAccessGates;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Az API hozzáférési kapui (EnsureApiAccessGates / 'api.gates'): 403 gépi
 * hibakóddal, FRISS adatból - a JWT-claimekből épített részleges user nem
 * dönthet. A webes oldal megfelelői: lásd a LegalCompliance/, RegionGuard/ és
 * EmailVerificationRequiredTest tesztjeit (ugyanazt az AccessGateService-t
 * használják).
 */
class ApiAccessGatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legal-compliance.trust_country_header' => false, 'legal-compliance.test_country_code' => 'HU']);

        Route::middleware(['api', 'jwt.auth', 'api.gates'])->get('/api/v1/__test/gated', fn (Request $request) => [
            'id' => $request->user()->id,
            'default_region_code' => $request->user()->default_region_code,
            'suspended' => $request->user()->suspended_at !== null,
        ]);
        Route::middleware(['api', 'jwt.auth', EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::LegalAcceptanceRequired)])
            ->get('/api/v1/__test/gated-skipping', fn () => 'ok');
        Route::middleware(['api', 'api.gates'])->get('/api/v1/__test/gated-without-token', fn () => 'ok');
    }

    private function tokenFor(User $user): string
    {
        return app(JwtService::class)->generate($user, (string) Str::uuid())->token;
    }

    private function gatedGet(User $user, string $path = '/api/v1/__test/gated'): TestResponse
    {
        return $this->withToken($this->tokenFor($user))->getJson($path);
    }

    private function seedEurope(): LegalRegion
    {
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);

        return $europe;
    }

    private function publishPrivacyPolicy(int $version): void
    {
        $document = LegalDocument::create(['type' => 'privacy_policy', 'legal_region_id' => null, 'version' => $version, 'is_published' => true]);
        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => LegalCountry::where('code', 'HU')->value('id'),
            'title' => 'Privacy',
            'content' => 'Privacy',
            'url' => 'https://example.test/privacy',
        ]);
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

    public function test_a_user_who_passes_every_gate_reaches_the_endpoint_with_the_full_user_model(): void
    {
        $this->seedEurope();
        $user = $this->euUser();

        $this->gatedGet($user)
            ->assertOk()
            ->assertExactJson(['id' => $user->id, 'default_region_code' => 'EU', 'suspended' => false]);
    }

    public function test_a_suspended_account_is_forbidden_even_when_the_token_was_issued_before_the_suspension(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($token)->getJson('/api/v1/__test/gated')
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.account_suspended'), 'error' => 'account_suspended']);
    }

    public function test_an_account_that_became_unverified_after_the_token_was_issued_is_forbidden(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['email_verified_at' => null])->save();

        $this->withToken($token)->getJson('/api/v1/__test/gated')
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.email_not_verified'), 'error' => 'email_not_verified']);
    }

    public function test_a_region_switch_inside_the_cooldown_is_forbidden(): void
    {
        config(['region-guard.region' => 'EU', 'region-guard.cooldown_minutes' => 180]);
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'US', 'switched_at' => now()->subMinutes(10)]);

        $this->gatedGet($user)
            ->assertForbidden()
            ->assertJsonPath('error', 'region_switch_cooldown');
    }

    public function test_the_region_switch_cooldown_reports_the_remaining_time(): void
    {
        $this->freezeTime();
        config(['region-guard.region' => 'EU', 'region-guard.cooldown_minutes' => 180]);
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'US', 'switched_at' => now()->subMinutes(10)]);

        $this->gatedGet($user)
            ->assertForbidden()
            ->assertJsonPath('error', 'region_switch_cooldown')
            ->assertJsonPath('retry_at', now()->addMinutes(170)->toIso8601String())
            ->assertJsonPath('retry_after_seconds', 170 * 60);
    }

    public function test_other_gates_carry_no_retry_details(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->withToken($token)->getJson('/api/v1/__test/gated')
            ->assertJsonMissingPath('retry_at')
            ->assertJsonMissingPath('retry_after_seconds');
    }

    public function test_a_region_switch_after_the_cooldown_passes_and_records_the_new_region(): void
    {
        config(['region-guard.region' => 'EU', 'region-guard.cooldown_minutes' => 180]);
        $user = User::factory()->create();
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'US', 'switched_at' => now()->subMinutes(181)]);

        $this->gatedGet($user)->assertOk();

        $this->assertDatabaseHas('user_regions', ['user_id' => $user->id, 'region_code' => 'EU']);
    }

    public function test_a_request_from_outside_the_users_region_needs_a_region_check(): void
    {
        $this->seedEurope();
        $user = $this->euUser(['default_region_code' => 'US', 'temp_region_code' => 'US']);

        $this->gatedGet($user)
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.region_check_required'), 'error' => 'region_check_required']);
    }

    public function test_an_unaccepted_legal_document_is_forbidden(): void
    {
        $this->seedEurope();
        $this->publishPrivacyPolicy(2);
        $user = $this->euUser(['accepted_compliance' => ['privacy_policy' => 1]]);

        $this->gatedGet($user)
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.legal_acceptance_required'), 'error' => 'legal_acceptance_required']);
    }

    public function test_an_accepted_legal_document_passes(): void
    {
        $this->seedEurope();
        $this->publishPrivacyPolicy(2);

        $this->gatedGet($this->euUser(['accepted_compliance' => ['privacy_policy' => 2]]))->assertOk();
    }

    public function test_an_incomplete_profile_is_forbidden(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->gatedGet($user)
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-auth.profile_incomplete'), 'error' => 'profile_incomplete']);
    }

    public function test_the_gates_are_evaluated_in_the_order_of_the_web_middleware_chain(): void
    {
        $this->seedEurope();
        $this->publishPrivacyPolicy(1);
        $user = $this->euUser(['default_region_code' => 'US', 'temp_region_code' => 'US']);
        $user->profile()->delete();

        $this->gatedGet($user)->assertJsonPath('error', 'region_check_required');

        $user->forceFill(['default_region_code' => 'EU', 'temp_region_code' => 'EU'])->save();
        $this->gatedGet($user)->assertJsonPath('error', 'legal_acceptance_required');

        $user->forceFill(['accepted_compliance' => ['privacy_policy' => 1]])->save();
        $this->gatedGet($user)->assertJsonPath('error', 'profile_incomplete');

        $user->forceFill(['suspended_at' => now()])->save();
        $this->gatedGet($user)->assertJsonPath('error', 'account_suspended');
    }

    public function test_a_route_can_skip_specific_gates(): void
    {
        $this->seedEurope();
        $this->publishPrivacyPolicy(1);
        $user = $this->euUser();
        $user->profile()->delete();

        $this->gatedGet($user, '/api/v1/__test/gated-skipping')->assertOk();

        $user->forceFill(['suspended_at' => now()])->save();
        $this->gatedGet($user, '/api/v1/__test/gated-skipping')->assertJsonPath('error', 'account_suspended');
    }

    public function test_a_deleted_users_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->delete();

        $this->withToken($token)->getJson('/api/v1/__test/gated')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_invalid');
    }

    public function test_a_request_without_a_token_is_unauthorized(): void
    {
        $this->getJson('/api/v1/__test/gated')->assertUnauthorized()->assertJsonPath('error', 'token_missing');
        $this->getJson('/api/v1/__test/gated-without-token')->assertUnauthorized()->assertJsonPath('error', 'token_invalid');
    }
}
