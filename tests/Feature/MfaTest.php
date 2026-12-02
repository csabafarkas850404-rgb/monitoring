<?php

namespace Tests\Feature;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Notifications\MfaEmailCodeNotification;
use App\Services\MfaService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mfa.enabled', true);
        config()->set('mfa.methods', ['email', 'totp']);
    }

    public function test_a_regular_user_is_not_asked_for_mfa(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk();
    }

    public function test_an_admin_is_redirected_to_the_challenge_until_verified(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.ai-usage.index'))->assertRedirect(route('mfa.challenge'));
        $this->actingAs($admin)->getJson(route('admin.ai-usage.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('mfa.challenge'))->assertOk();
    }

    public function test_mfa_can_be_turned_off_in_config(): void
    {
        config()->set('mfa.enabled', false);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.ai-usage.index'))->assertOk();
    }

    public function test_an_admin_can_verify_with_an_email_code(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.ai-usage.index'));
        $this->actingAs($admin)->post(route('mfa.email.send'))->assertRedirect(route('mfa.challenge', ['method' => 'email']));

        $code = null;
        Notification::assertSentTo($admin, MfaEmailCodeNotification::class, function (MfaEmailCodeNotification $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->actingAs($admin)
            ->post(route('mfa.verify'), ['method' => 'email', 'code' => $code])
            ->assertRedirect(route('admin.ai-usage.index'));

        $this->actingAs($admin)->get(route('admin.ai-usage.index'))->assertOk();

        // Egyszer használatos: ugyanaz a kód másodszor már nem jó.
        $this->assertFalse(app(MfaService::class)->verifyEmailCode($admin, $code));
    }

    /**
     * A kereten túli tippet maga a kódellenőrzés utasítja el (a helyes kódot
     * is) - lásd MfaService::reserveAttempt().
     */
    public function test_the_code_check_itself_refuses_guesses_beyond_the_limit(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('mfa.email.send'));
        $code = null;
        Notification::assertSentTo($admin, MfaEmailCodeNotification::class, function (MfaEmailCodeNotification $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });
        $service = app(MfaService::class);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < (int) config('mfa.max_attempts'); $i++) {
            $service->verifyEmailCode($admin, $wrongCode);
        }

        $this->assertFalse($service->verifyEmailCode($admin, $code));
    }

    public function test_repeated_wrong_codes_lock_the_verification(): void
    {
        $admin = User::factory()->admin()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->post(route('mfa.verify'), ['method' => 'email', 'code' => '000000']);
        }

        $this->actingAs($admin)
            ->post(route('mfa.verify'), ['method' => 'email', 'code' => '000000'])
            ->assertSessionHasErrors(['code' => __('mfa.locked', ['minutes' => 15])]);
    }

    public function test_an_admin_can_set_up_and_use_google_authenticator(): void
    {
        config()->set('mfa.methods', ['totp']);
        $admin = User::factory()->admin()->create();

        // Csak TOTP engedélyezett és még nincs beállítva: a beállítás maga a második lépés.
        $this->actingAs($admin)->get(route('mfa.challenge'))->assertRedirect(route('mfa.totp.show'));
        $this->actingAs($admin)->get(route('mfa.totp.show'))->assertOk()->assertSee('<svg', false);
        $this->actingAs($admin)->post(route('mfa.email.send'))->assertNotFound();

        $secret = session(MfaService::PENDING_TOTP_SECRET_KEY);
        $this->actingAs($admin)
            ->post(route('mfa.totp.confirm'), ['code' => Totp::codeAt($secret, Totp::timestepAt())])
            ->assertRedirect(route('home'));

        $admin->refresh();
        $this->assertNotNull($admin->mfa_totp_confirmed_at);
        $this->assertSame($secret, $admin->mfa_totp_secret);
        $this->actingAs($admin)->get(route('admin.ai-usage.index'))->assertOk();
    }

    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $admin = User::factory()->admin()->create();
        $secret = Totp::generateSecret();
        $admin->forceFill(['mfa_totp_secret' => $secret, 'mfa_totp_confirmed_at' => now()])->save();
        $code = Totp::codeAt($secret, Totp::timestepAt());

        $mfa = app(MfaService::class);
        $this->assertTrue($mfa->verifyTotp($admin, $code));
        $this->assertFalse($mfa->verifyTotp($admin, $code));
    }

    public function test_the_totp_setup_needs_a_verified_session_when_email_is_available(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('mfa.totp.show'))->assertRedirect(route('mfa.challenge'));
    }

    public function test_the_reset_command_clears_the_totp_setup(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->forceFill(['mfa_totp_secret' => Totp::generateSecret(), 'mfa_totp_confirmed_at' => now()])->save();

        $this->artisan('mfa:reset', ['email' => $admin->email])->assertSuccessful();

        $this->assertNull($admin->fresh()->mfa_totp_confirmed_at);
    }

    public function test_wrong_codes_and_the_resulting_lockout_are_audited(): void
    {
        $admin = User::factory()->admin()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->post(route('mfa.verify'), ['method' => 'email', 'code' => '000000']);
        }

        Bus::assertDispatchedTimes(RecordHybridAuditLogJob::class, 6);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'mfa_failed'
            && $job->auditableId === (string) $admin->id
            && $job->newValues === ['method' => 'email']);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'mfa_lockout'
            && $job->auditableId === (string) $admin->id);
    }

    public function test_sending_the_email_code_and_the_successful_verification_are_audited(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);
        $this->actingAs($admin)->post(route('mfa.email.send'));
        $code = null;
        Notification::assertSentTo($admin, MfaEmailCodeNotification::class, function (MfaEmailCodeNotification $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $this->actingAs($admin)->post(route('mfa.verify'), ['method' => 'email', 'code' => $code]);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'mfa_email_code_sent'
            && $job->auditableId === (string) $admin->id);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'mfa_verified'
            && $job->auditableId === (string) $admin->id
            && $job->newValues === ['method' => 'email']);
    }

    private function adminWithTotp(): User
    {
        $admin = User::factory()->admin()->create();
        $admin->forceFill(['mfa_totp_secret' => Totp::generateSecret(), 'mfa_totp_confirmed_at' => now()])->save();

        return $admin;
    }

    public function test_an_admin_can_disable_totp_after_confirming_the_password(): void
    {
        $admin = $this->adminWithTotp();

        $response = $this->actingAs($admin)
            ->withSession([MfaService::SESSION_KEY => $admin->id, 'auth.password_confirmed_at' => time()])
            ->delete(route('mfa.totp.destroy'));

        $response->assertRedirect(route('mfa.totp.show'));
        $response->assertSessionHas('success', __('mfa.totp_disabled'));
        $admin->refresh();
        $this->assertNull($admin->mfa_totp_secret);
        $this->assertNull($admin->mfa_totp_confirmed_at);
    }

    /**
     * Külön mfa_totp_* esemény nincs: a User modell HasQueuedAudits traitje
     * már "updated" eseményként naplózza (aktorral, IP-vel), a titkos kulcs
     * maszkolva. Ez a teszt azt őrzi, hogy a két mező ne kerüljön ki az
     * auditból.
     */
    public function test_disabling_totp_is_audited_with_the_secret_redacted(): void
    {
        $admin = $this->adminWithTotp();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($admin)
            ->withSession([MfaService::SESSION_KEY => $admin->id, 'auth.password_confirmed_at' => time()])
            ->delete(route('mfa.totp.destroy'));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'updated'
            && $job->auditableType === User::class
            && $job->auditableId === (string) $admin->id
            && $job->userId === $admin->id
            && array_key_exists('mfa_totp_confirmed_at', $job->newValues)
            && $job->newValues['mfa_totp_confirmed_at'] === null
            && $job->oldValues['mfa_totp_secret'] === '[REDACTED]');
    }

    public function test_disabling_totp_without_a_recent_password_confirmation_redirects_to_the_confirmation_page(): void
    {
        $admin = $this->adminWithTotp();

        $response = $this->actingAs($admin)
            ->withSession([MfaService::SESSION_KEY => $admin->id])
            ->delete(route('mfa.totp.destroy'));

        $response->assertRedirect(route('password.confirm'));
        $this->assertNotNull($admin->fresh()->mfa_totp_confirmed_at);
    }

    public function test_disabling_totp_requires_a_verified_mfa_session(): void
    {
        $admin = $this->adminWithTotp();

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('mfa.totp.destroy'));

        $response->assertRedirect(route('mfa.challenge'));
        $this->assertNotNull($admin->fresh()->mfa_totp_confirmed_at);
    }

    public function test_totp_cannot_be_disabled_when_email_is_not_an_allowed_fallback(): void
    {
        config()->set('mfa.methods', ['totp']);
        $admin = $this->adminWithTotp();

        $response = $this->actingAs($admin)
            ->withSession([MfaService::SESSION_KEY => $admin->id, 'auth.password_confirmed_at' => time()])
            ->delete(route('mfa.totp.destroy'));

        $response->assertNotFound();
        $this->assertNotNull($admin->fresh()->mfa_totp_confirmed_at);
    }
}
