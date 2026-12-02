<?php

namespace Tests\Feature\Api;

use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\VerifyEmailQueued;
use App\Services\EmailActivationBindingStore;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * POST /api/v1/auth/email/resend és /email/verify (App\Http\Controllers\Api\
 * EmailVerificationController).
 */
class EmailVerificationControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Az aktiváló levél linkjének paraméterei, ahogy az app a universal linkből kiolvassa.
     *
     * @return array{id: int, hash: string, expires: string, signature: string}
     */
    private function linkParameters(User $user, ?int $minutes = 60): array
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
            'expires' => $query['expires'],
            'signature' => $query['signature'],
        ];
    }

    // ---------- resend ----------

    public function test_resend_sends_a_new_activation_email_to_an_unverified_account(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/auth/email/resend', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('status', 'verification_email_requested');

        Notification::assertSentTo($user, VerifyEmailQueued::class);
    }

    public function test_resend_answers_identically_for_unknown_and_verified_accounts(): void
    {
        Notification::fake();
        $verified = User::factory()->create();
        $unverified = User::factory()->unverified()->create();

        $known = $this->postJson('/api/v1/auth/email/resend', ['email' => $unverified->email])->json();
        $verifiedResponse = $this->postJson('/api/v1/auth/email/resend', ['email' => $verified->email])->json();
        $unknown = $this->postJson('/api/v1/auth/email/resend', ['email' => 'nobody@example.com'])->json();

        $this->assertSame($known, $verifiedResponse);
        $this->assertSame($known, $unknown);
        Notification::assertSentToTimes($unverified, VerifyEmailQueued::class, 1);
        Notification::assertNotSentTo($verified, VerifyEmailQueued::class);
    }

    public function test_resend_validates_the_email(): void
    {
        $this->postJson('/api/v1/auth/email/resend', ['email' => 'not-an-email'])->assertJsonValidationErrors('email');
    }

    public function test_resend_is_throttled_per_email_regardless_of_the_ip(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.1.{$i}"])
                ->postJson('/api/v1/auth/email/resend', ['email' => $user->email])->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.99'])
            ->postJson('/api/v1/auth/email/resend', ['email' => $user->email])
            ->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyEmailQueued::class, 5);
    }

    public function test_resend_is_throttled_per_ip_like_the_web_route(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->postJson('/api/v1/auth/email/resend', ['email' => "ip{$i}@example.com"])->assertOk();
        }

        $this->postJson('/api/v1/auth/email/resend', ['email' => 'ip7@example.com'])->assertTooManyRequests();
    }

    // ---------- verify ----------

    public function test_verify_activates_a_password_account_with_the_correct_password(): void
    {
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('status', 'verified');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertNotNull($user->fresh()->password);
        Event::assertDispatched(Verified::class);
    }

    public function test_verify_needs_the_account_password(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/auth/email/verify', $this->linkParameters($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verify_locks_the_password_after_repeated_failures(): void
    {
        $user = User::factory()->unverified()->create();

        // Az IP-korlát 6/perc, a jelszó-zár 5 hibás próba után lép be: 5 hiba, majd a 6. már zárt.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'password' => 'wrong-password'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertJsonPath('error', 'too_many_requests');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    /**
     * A jelszó nélküli (social, SMS) aktiválatlan fiók aktiválása átvétel: a
     * link a postafiók birtokát bizonyítja, a regisztráló belépési módjait nem.
     */
    public function test_verify_claims_a_passwordless_unverified_account(): void
    {
        $user = User::factory()->unverified()->create(['password' => null]);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'fb-1']);

        $this->postJson('/api/v1/auth/email/verify', $this->linkParameters($user))->assertOk();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('social_accounts', 0);
    }

    /**
     * Az activation_token csak a jelszó nélküli fiók átvétel-mentességét adja: a
     * jelszavas fióknál a jelszó továbbra is kell.
     */
    public function test_an_activation_token_does_not_replace_the_password_of_a_password_account(): void
    {
        $user = User::factory()->unverified()->create();
        $token = app(EmailActivationBindingStore::class)->issue($user);

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'activation_token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors(['password' => __('api-auth.verification_password_required')]);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_activation_token_of_a_passwordless_account_activates_it_without_the_claim_and_works_once(): void
    {
        $user = User::factory()->unverified()->create(['password' => null]);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'fb-1']);
        $token = app(EmailActivationBindingStore::class)->issue($user);

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'activation_token' => $token])->assertOk();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('social_accounts', 1);
        $this->assertFalse(app(EmailActivationBindingStore::class)->matches($user, $token));
    }

    public function test_an_activation_token_of_another_account_is_not_accepted(): void
    {
        $user = User::factory()->unverified()->create(['password' => null]);
        $other = User::factory()->unverified()->create(['password' => null]);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'fb-1']);
        $otherToken = app(EmailActivationBindingStore::class)->issue($other);

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'activation_token' => $otherToken])->assertOk();

        // Átvétel: a Facebook-kötés törlődött.
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_verify_is_idempotent_for_an_already_verified_account(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/email/verify', $this->linkParameters($user))
            ->assertOk()
            ->assertJsonPath('status', 'verified');
    }

    public function test_verify_rejects_a_tampered_signature(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'signature' => str_repeat('a', 64), 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error', 'invalid_verification_link');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verify_rejects_an_expired_link(): void
    {
        $user = User::factory()->unverified()->create();
        $parameters = $this->linkParameters($user, 60);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/email/verify', [...$parameters, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error', 'invalid_verification_link');
    }

    public function test_verify_rejects_a_link_whose_hash_does_not_match_the_current_email(): void
    {
        $user = User::factory()->unverified()->create();
        $parameters = $this->linkParameters($user);
        $user->forceFill(['email' => 'changed@example.com'])->save();

        $this->postJson('/api/v1/auth/email/verify', [...$parameters, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error', 'invalid_verification_link');
    }

    public function test_verify_rejects_a_link_for_an_unknown_account_like_any_other_bad_link(): void
    {
        $user = User::factory()->unverified()->create();
        $parameters = $this->linkParameters($user);
        $user->delete();

        $this->postJson('/api/v1/auth/email/verify', [...$parameters, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('error', 'invalid_verification_link');
    }

    public function test_verify_validates_the_link_parameters(): void
    {
        $this->postJson('/api/v1/auth/email/verify', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id', 'hash', 'expires', 'signature']);
    }

    public function test_verify_is_throttled_per_ip_like_the_web_route(): void
    {
        $user = User::factory()->unverified()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/email/verify', [...$this->linkParameters($user), 'signature' => str_repeat('a', 64)])->assertForbidden();
        }

        $this->postJson('/api/v1/auth/email/verify', $this->linkParameters($user))->assertTooManyRequests();
    }
}
