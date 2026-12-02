<?php

namespace Tests\Feature\Api;

use App\Contracts\LegalAcceptanceRepository;
use App\Enums\AbuseSignalKind;
use App\Models\User;
use App\Notifications\VerifyEmailQueued;
use App\Services\AbuseBlocklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Mockery;
use RuntimeException;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * POST /api/v1/auth/register (App\Http\Controllers\Api\RegisterController): a
 * webes jelszavas regisztráció mezői és szabályai, token nélküli 201 válasszal.
 */
class RegisterControllerTest extends TestCase
{
    use RefreshDatabase, SeedsLegalCompliance;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'mobil.elek@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'country_code' => 'HU',
            'terms' => 1,
        ], $overrides);
    }

    public function test_registration_creates_an_unverified_user_without_a_token_and_sends_the_activation_email(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();

        $response = $this->postJson('/api/v1/auth/register', $this->validPayload());

        $response->assertCreated()
            ->assertExactJson([
                'status' => 'verification_required',
                'message' => __('api-auth.registered_verification_sent'),
                'email' => 'mobil.elek@example.com',
            ]);
        $this->assertArrayNotHasKey('access_token', $response->json());

        $user = User::where('email', 'mobil.elek@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertSame('HU', $user->default_country_code);
        $this->assertSame('EU', $user->default_region_code);
        $this->assertDatabaseCount('refresh_tokens', 0);
        $this->assertDatabaseHas('legal_acceptances', ['user_id' => $user->id, 'type' => 'terms', 'region_code' => 'EU']);
        $this->assertDatabaseHas('legal_acceptances', ['user_id' => $user->id, 'type' => 'privacy_policy', 'region_code' => 'EU']);
        Notification::assertSentTo($user, VerifyEmailQueued::class);
    }

    public function test_registration_stores_the_locale_of_the_request(): void
    {
        $this->seedLegalCompliance();

        $this->withHeader('Accept-Language', 'de')->postJson('/api/v1/auth/register', $this->validPayload())->assertCreated();

        $this->assertSame('de', User::where('email', 'mobil.elek@example.com')->value('locale'));
    }

    public function test_registration_validates_the_fields_like_the_web_form(): void
    {
        $this->seedLegalCompliance();

        $this->postJson('/api/v1/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'validation_failed')
            ->assertJsonValidationErrors(['email', 'password', 'country_code']);

        $this->postJson('/api/v1/auth/register', $this->validPayload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/auth/register', $this->validPayload(['password_confirmation' => 'Different123!']))
            ->assertJsonValidationErrors('password');

        $payload = $this->validPayload();
        unset($payload['terms']);
        $this->postJson('/api/v1/auth/register', $payload)->assertJsonValidationErrors('terms');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_does_not_need_a_turnstile_or_honeypot_field(): void
    {
        config(['services.turnstile.secret' => 'configured-secret']);
        $this->seedLegalCompliance();

        $this->postJson('/api/v1/auth/register', $this->validPayload())->assertCreated();
    }

    public function test_registration_rejects_a_taken_email(): void
    {
        $this->seedLegalCompliance();
        User::factory()->create(['email' => 'mobil.elek@example.com']);

        $this->postJson('/api/v1/auth/register', $this->validPayload())->assertJsonValidationErrors('email');
    }

    public function test_registration_rejects_a_blocklisted_email(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'mobil.elek@example.com');

        $this->postJson('/api/v1/auth/register', $this->validPayload())->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_failed_acceptance_log_leaves_no_half_created_account(): void
    {
        Exceptions::fake();
        $this->seedLegalCompliance();
        $acceptances = Mockery::mock(LegalAcceptanceRepository::class);
        $acceptances->shouldReceive('logAcceptance')->andThrow(new RuntimeException('A jogi napló nem érhető el.'));
        $this->app->instance(LegalAcceptanceRepository::class, $acceptances);

        $this->postJson('/api/v1/auth/register', $this->validPayload())
            ->assertServerError()
            ->assertJsonPath('error', 'server_error');

        $this->assertDatabaseMissing('users', ['email' => 'mobil.elek@example.com']);
    }

    public function test_registration_is_throttled_per_ip_like_the_web_route(): void
    {
        $this->seedLegalCompliance();

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/register', $this->validPayload(['email' => "ip.user{$i}@example.com"]))->assertCreated();
        }

        $this->postJson('/api/v1/auth/register', $this->validPayload(['email' => 'ip.user6@example.com']))
            ->assertTooManyRequests()
            ->assertJsonPath('error', 'too_many_requests');
    }

    /**
     * Elosztott támadás: minden kérés más IP-ről jön, de ugyanarra a címre -
     * az IP-független, címenkénti korlát megfogja.
     */
    public function test_registration_is_throttled_per_email_regardless_of_the_ip(): void
    {
        $this->seedLegalCompliance();
        User::factory()->create(['email' => 'victim@example.com']);

        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/v1/auth/register', $this->validPayload(['email' => 'victim@example.com']))
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/api/v1/auth/register', $this->validPayload(['email' => 'Victim@Example.com']))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
}
