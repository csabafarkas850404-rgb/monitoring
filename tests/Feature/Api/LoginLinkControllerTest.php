<?php

namespace Tests\Feature\Api;

use App\Enums\LoginMethod;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * POST /api/v1/auth/link/send és /link/consume (App\Http\Controllers\Api\
 * LoginLinkController). A telefonos belépés e-mailes megerősítésével
 * (challenge_id) együtt lásd PhoneLoginControllerTest.
 */
class LoginLinkControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function requestToken(User $user): string
    {
        $this->postJson('/api/v1/auth/link/send', ['email' => $user->email])->assertOk();

        $token = null;
        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) use (&$token): bool {
            $token = Str::afterLast($notification->url, '/');

            return true;
        });

        return $token;
    }

    // ---------- send ----------

    public function test_send_emails_the_link_to_an_existing_user_and_returns_a_challenge_id(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/link/send', ['email' => $user->email]);

        $response->assertOk()->assertJsonStructure(['challenge_id', 'resend_after']);
        $this->assertSame(40, strlen($response->json('challenge_id')));
        Notification::assertSentTo($user, LoginLinkNotification::class);
    }

    public function test_send_answers_an_unknown_email_the_same_way_without_sending_anything(): void
    {
        $this->postJson('/api/v1/auth/link/send', ['email' => 'nobody@example.com'])
            ->assertOk()->assertJsonStructure(['challenge_id', 'resend_after']);

        Notification::assertNothingSent();
    }

    public function test_send_makes_the_user_wait_before_requesting_another_link(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/link/send', ['email' => $user->email])->assertOk();

        $this->postJson('/api/v1/auth/link/send', ['email' => $user->email])
            ->assertStatus(429)->assertJsonPath('error', 'resend_wait')->assertHeader('Retry-After');
        // A várakozás ismeretlen címnél is ugyanúgy él: nem derül ki, van-e fiók.
        $this->postJson('/api/v1/auth/link/send', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/link/send', ['email' => 'nobody@example.com'])->assertStatus(429);

        Notification::assertSentToTimes($user, LoginLinkNotification::class, 1);
    }

    public function test_send_validates_the_email_and_is_not_found_when_the_login_link_is_disabled(): void
    {
        $this->postJson('/api/v1/auth/link/send', ['email' => 'nem-email'])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        config(['login.methods.email_link' => false]);
        $this->postJson('/api/v1/auth/link/send', ['email' => 'a@example.com'])->assertNotFound();
    }

    public function test_send_is_throttled_per_ip(): void
    {
        config(['login.email_link.resend_seconds' => 0]);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/link/send', ['email' => "nobody{$i}@example.com"])->assertOk();
        }

        $this->postJson('/api/v1/auth/link/send', ['email' => 'nobody7@example.com'])->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
    }

    // ---------- consume ----------

    public function test_consume_signs_the_user_in_with_a_token_pair_and_the_link_is_single_use(): void
    {
        $user = User::factory()->create();
        $token = $this->requestToken($user);

        $response = $this->postJson('/api/v1/auth/link/consume', ['token' => $token]);

        $response->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('removed_sign_in_methods', [])
            ->assertJsonStructure(['access_token', 'refresh_token']);
        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->count());
        $this->postJson('/api/v1/auth/link/consume', ['token' => $token])
            ->assertForbidden()->assertJsonPath('error', 'invalid_login_link');
    }

    public function test_consume_with_an_unknown_or_malformed_token_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/link/consume', ['token' => Str::random(64)])
            ->assertForbidden()->assertJsonPath('error', 'invalid_login_link');
        $this->postJson('/api/v1/auth/link/consume', ['token' => 'rovid'])->assertUnprocessable()->assertJsonValidationErrors(['token']);
        $this->postJson('/api/v1/auth/link/consume', [])->assertUnprocessable();
    }

    public function test_consume_is_audited_as_an_email_link_login(): void
    {
        $user = User::factory()->create();
        $token = $this->requestToken($user);
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $token])->assertOk();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === LoginMethod::EmailLink->value);
    }

    public function test_consume_activates_an_unverified_account_as_a_claim_removing_its_other_sign_in_methods(): void
    {
        $user = User::factory()->unverified()->create();
        $user->setVerifiedPhone('+36301234567');
        $user->save();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
        $token = $this->requestToken($user);

        $response = $this->postJson('/api/v1/auth/link/consume', ['token' => $token]);

        $response->assertOk()->assertJsonPath('removed_sign_in_methods', ['password', 'phone', 'google']);
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertNull($user->phone_hash);
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_consume_does_not_sign_in_a_suspended_account(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();
        $token = $this->requestToken($user);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $token])
            ->assertForbidden()->assertJsonPath('error', 'account_suspended');
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_consume_is_not_found_when_the_login_link_is_disabled(): void
    {
        config(['login.methods.email_link' => false]);

        $this->postJson('/api/v1/auth/link/consume', ['token' => Str::random(64)])->assertNotFound();
    }

    public function test_consume_ignores_a_challenge_id_that_does_not_belong_to_a_pending_confirmation(): void
    {
        $user = User::factory()->create();
        $token = $this->requestToken($user);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $token, 'challenge_id' => Str::random(40)])
            ->assertOk()->assertJsonPath('status', 'authenticated');
    }
}
