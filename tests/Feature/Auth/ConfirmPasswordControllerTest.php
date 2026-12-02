<?php

namespace Tests\Feature\Auth;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use App\Notifications\IdentityConfirmationCodeNotification;
use App\Services\IdentityConfirmationCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A password.confirm oldal: jelszavas usernél a jelszót kéri, jelszó
 * nélküli fióknál (social, belépő link, telefon) egy emailben küldött kódot
 * (lásd App\Services\IdentityConfirmationCodeService).
 */
class ConfirmPasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A kód elküldése, ahogy a user teszi - a visszaadott kód az, ami az
     * emailben van.
     */
    private function sendCode(User $user): string
    {
        $this->actingAs($user)->post(route('password.confirm.code'));

        $code = null;
        Notification::assertSentTo($user, IdentityConfirmationCodeNotification::class, function (IdentityConfirmationCodeNotification $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    public function test_a_user_with_a_password_confirms_with_the_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Jelszo123!')]);

        $response = $this->actingAs($user)
            ->withSession(['url.intended' => route('account.edit')])
            ->post(route('password.confirm'), ['password' => 'Jelszo123!']);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_a_user_with_a_password_cannot_request_an_email_code(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('password.confirm.code'));

        $response->assertNotFound();
        Notification::assertNothingSent();
    }

    /**
     * Egy email-kód a jelszavas usernél a jelszót nem válthatja ki - az
     * erősebb faktort gyengítené.
     */
    public function test_a_user_with_a_password_cannot_confirm_with_a_code_instead_of_the_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from(route('password.confirm'))->post(route('password.confirm'), ['code' => '123456']);

        $response->assertSessionHasErrors('password');
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_a_user_without_a_password_is_offered_an_email_code_instead_of_a_password(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertViewIs('auth.passwords.confirm-code');
        $response->assertSee(__('auth.confirm_code.send'));
        $response->assertDontSee('name="password"', false);
    }

    public function test_sending_the_code_emails_it_and_shows_the_code_form(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)->post(route('password.confirm.code'));

        $response->assertRedirect(route('password.confirm'));
        $response->assertSessionHas('status', __('auth.confirm_code.sent', ['email' => $user->email]));
        Notification::assertSentToTimes($user, IdentityConfirmationCodeNotification::class, 1);
        $this->actingAs($user)->get(route('password.confirm'))->assertSee('name="code"', false);
    }

    public function test_the_emailed_code_confirms_the_session_and_returns_to_the_intended_page(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $code = $this->sendCode($user);

        $response = $this->actingAs($user)
            ->withSession(['url.intended' => route('account.edit')])
            ->post(route('password.confirm'), ['code' => $code]);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $code = $this->sendCode($user);

        $response = $this->actingAs($user)->from(route('password.confirm'))
            ->post(route('password.confirm'), ['code' => $code === '000000' ? '111111' : '000000']);

        $response->assertSessionHasErrors(['code' => __('auth.confirm_code.invalid')]);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_an_expired_code_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $code = $this->sendCode($user);
        $this->travel(11)->minutes();

        $response = $this->actingAs($user)->from(route('password.confirm'))->post(route('password.confirm'), ['code' => $code]);

        $response->assertSessionHasErrors(['code' => __('auth.confirm_code.invalid')]);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_repeated_wrong_codes_lock_the_confirmation_even_for_the_right_code(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $code = $this->sendCode($user);
        $wrongCode = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('password.confirm'), ['code' => $wrongCode]);
        }

        $response = $this->actingAs($user)->from(route('password.confirm'))->post(route('password.confirm'), ['code' => $code]);

        $response->assertSessionHasErrors(['code' => __('auth.confirm_code.locked', ['minutes' => 15])]);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    /**
     * Egy ellopott sessionnel a jelszó korábban korlátlanul próbálgatható volt
     * (a password.confirm mögötti e-mail- és jelszócseréhez).
     */
    public function test_password_guessing_on_the_confirmation_is_throttled(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Jelszo123!')]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('password.confirm'), ['password' => 'rossz-jelszo-'.$i])->assertRedirect();
        }

        $this->actingAs($user)->post(route('password.confirm'), ['password' => 'Jelszo123!'])->assertTooManyRequests();
    }

    /**
     * Mint egy párhuzamos kérés, ami a zárolás-ellenőrzés után, de a számlálás
     * előtt érkezett: a kereten túli tippet maga a kódellenőrzés utasítja el,
     * a helyes kódot is. Korábban a számláló csak a hibás kód után nőtt, így
     * párhuzamos kérésekkel több tipp is leadható volt.
     */
    public function test_the_code_check_itself_refuses_guesses_beyond_the_limit(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $code = $this->sendCode($user);
        $wrongCode = $code === '000000' ? '111111' : '000000';
        $service = app(IdentityConfirmationCodeService::class);

        for ($i = 0; $i < (int) config('login.confirm_code.max_attempts'); $i++) {
            $service->verifyCode($user, $wrongCode);
        }

        $this->assertFalse($service->verifyCode($user, $code));
    }

    public function test_a_new_code_cannot_be_requested_within_the_resend_wait(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $this->sendCode($user);

        $response = $this->actingAs($user)->post(route('password.confirm.code'));

        $response->assertSessionHasErrors('code');
        Notification::assertSentToTimes($user, IdentityConfirmationCodeNotification::class, 1);
    }

    public function test_sending_the_code_wrong_codes_and_the_lockout_are_audited(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);
        $code = $this->sendCode($user);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('password.confirm'), ['code' => $wrongCode]);
        }

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'identity_confirmation_code_sent'
            && $job->auditableId === (string) $user->id);
        Bus::assertDispatchedTimes(fn (RecordHybridAuditLogJob $job): bool => $job->event === 'identity_confirmation_failed', 5);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'identity_confirmation_lockout'
            && $job->newValues === ['lockout_minutes' => 15]);
    }
}
