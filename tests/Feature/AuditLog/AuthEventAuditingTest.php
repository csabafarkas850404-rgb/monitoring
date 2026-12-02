<?php

namespace Tests\Feature\AuditLog;

use App\Enums\LoginMethod;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A bejelentkezéssel/kijelentkezéssel/jelszó-visszaállítással kapcsolatos
 * auditálás nem az App\Traits\HasQueuedAudits-en (Eloquent modell
 * created/updated/deleted) megy, hanem közvetlenül Laravel auth eseményekre
 * feliratkozó listenereken (app/Listeners/Log*) - lásd bootstrap/app.php
 * ->withEvents() (enélkül ezek egyáltalán nem regisztrálódnának, mivel a
 * projektben nincs EventServiceProvider).
 */
class AuthEventAuditingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_successful_login_dispatches_an_audit_job(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'login'
                && $job->auditableType === User::class
                && $job->auditableId === (string) $user->id
                && $job->userId === $user->id;
        });
    }

    public function test_a_failed_login_with_a_known_email_is_audited_against_that_user(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'login_failed'
                && $job->auditableType === User::class
                && $job->auditableId === (string) $user->id
                // A jelszó SOHA nem kerülhet be a naplózott értékek közé.
                && ! in_array('wrong-password', $job->newValues, true);
        });
    }

    public function test_a_failed_login_with_an_unknown_email_is_audited_without_a_real_user(): void
    {
        Bus::fake();
        $this->post('/login', ['email' => 'nincs-ilyen@example.com', 'password' => 'whatever']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) {
            return $job->event === 'login_failed'
                && $job->auditableType === 'AuthEvent'
                && $job->auditableId === 'nincs-ilyen@example.com'
                && $job->userId === null;
        });
    }

    public function test_a_lockout_after_too_many_failed_attempts_dispatches_an_audit_job(): void
    {
        $user = User::factory()->create();

        // A LoginController AuthenticatesUsers traitje (ThrottlesLogins)
        // alapértelmezetten 5 sikertelen próbálkozás után zárol.
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        Bus::fake();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'login_lockout'
                && $job->auditableType === 'AuthEvent'
                && $job->auditableId === $user->email;
        });
    }

    public function test_a_password_reset_dispatches_an_audit_job_without_the_new_password(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        event(new PasswordReset($user));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'password_reset'
                && $job->auditableId === (string) $user->id
                && $job->oldValues === []
                && $job->newValues === [];
        });
    }

    public function test_logout_dispatches_an_audit_job(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        $this->actingAs($user)->post('/logout');

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'logout' && $job->auditableId === (string) $user->id;
        });
    }

    public function test_a_password_login_records_the_login_method(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === LoginMethod::Password->value);
    }

    /**
     * A SessionGuard a "remember me" cookie-s visszaléptetéskor is Login
     * eseményt küld - ez nem keveredhet egy valódi bejelentkezéssel.
     */
    public function test_a_remember_cookie_reauthentication_is_recorded_as_such(): void
    {
        $user = User::factory()->create();
        $user->setRememberToken($token = Str::random(60));
        $user->save();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->withCookie(Auth::guard()->getRecallerName(), $user->id.'|'.$token.'|'.$user->getAuthPassword())->get('/home');

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->auditableId === (string) $user->id
            && $job->newValues['method'] === LoginMethod::RememberCookie->value);
    }

    public function test_a_login_records_the_method_and_the_provider_the_login_code_announced(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        app(AuditContext::class)->loggingInWith(LoginMethod::Social, 'google');
        Auth::login($user);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === LoginMethod::Social->value
            && $job->newValues['provider'] === 'google');
    }

    public function test_the_login_right_after_registration_records_the_registration_method(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        event(new Registered($user));
        Auth::login($user);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === LoginMethod::Registration->value);
    }

    public function test_impersonation_is_audited_as_an_admin_action_instead_of_a_login(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'impersonation_started'
            && $job->auditableId === (string) $target->id
            && $job->userId === $admin->id);
        Bus::assertNotDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login');
    }

    public function test_changes_made_during_impersonation_record_the_impersonating_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $target->setVerifiedPhone('+36301234567');
        $target->save();
        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.phone.destroy'));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'updated'
            && $job->auditableId === (string) $target->id
            && $job->userId === $target->id
            && $job->context['impersonator_id'] === $admin->id);
    }

    public function test_stopping_impersonation_is_audited_as_an_admin_action_instead_of_a_login(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->post('/impersonate/stop');

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'impersonation_stopped'
            && $job->auditableId === (string) $target->id
            && $job->userId === $admin->id);
        Bus::assertNotDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login');
    }

    public function test_a_password_reset_link_requested_by_a_guest_is_audited_without_an_actor(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->post('/password/email', ['email' => $user->email]);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'password_reset_link_sent'
            && $job->auditableId === (string) $user->id
            && $job->userId === null);
    }

    public function test_a_password_reset_link_sent_by_an_admin_is_audited_with_the_admin_as_actor(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($admin)->post("/admin/users/{$user->id}/send-password-reset");

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'password_reset_link_sent'
            && $job->auditableId === (string) $user->id
            && $job->userId === $admin->id);
    }
}
