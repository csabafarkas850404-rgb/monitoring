<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\User;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\AppealDecisionNotification;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\IdentityConfirmationCodeNotification;
use App\Notifications\LoginLinkNotification;
use App\Notifications\MfaEmailCodeNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\PaymentActionRequiredNotification;
use App\Notifications\ReportOutcomeNotification;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Traits\Localizable;
use Laravel\Cashier\Payment;
use Stripe\PaymentIntent;
use Tests\TestCase;

class NotificationMailRenderTest extends TestCase
{
    use Localizable, RefreshDatabase;

    /**
     * A valós küldési útvonalon (Illuminate\Notifications\NotificationSender)
     * a locale-t a User::preferredLocale() (HasLocalePreference) alapján az
     * Illuminate\Support\Traits\Localizable::withLocale() állítja be a
     * toMail() köré - itt UGYANEZT a mechanizmust használjuk, hogy a teszt
     * a valós viselkedést tükrözze (a notification osztályok maguk már NEM
     * hívnak app()->setLocale()-t, lásd App\Models\User::preferredLocale()
     * docblockja).
     */
    public function test_verify_email_notification_renders_in_the_users_locale(): void
    {
        $user = User::factory()->create(['locale' => 'de']);

        $message = $this->withLocale(
            $user->preferredLocale(),
            fn () => (new VerifyEmailQueued('https://example.test/verify'))->toMail($user)->render()->toHtml(),
        );

        $this->assertStringContainsString('E-Mail-Adresse bestätigen', $message);
        $this->assertStringContainsString("Hallo {$user->name}!", $message);
    }

    public function test_reset_password_notification_renders_in_the_users_locale(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $message = $this->withLocale(
            $user->preferredLocale(),
            fn () => (new ResetPasswordQueued('test-token'))->toMail($user)->render()->toHtml(),
        );

        $this->assertStringContainsString('Jelszó visszaállítása', $message);
        $this->assertStringContainsString('test-token', $message);
    }

    /**
     * A korábbi, kézi app()->setLocale($notifiable->locale) hívás a User
     * HasLocalePreference nélküli állapotában a küldés UTÁN is megtartotta
     * (globálisan "kiszivárogtatta") a locale-t - egy redis queue workernél
     * ez a KÖVETKEZŐ, más userhez tartozó job renderelését is befolyásolta
     * volna. Most, hogy a locale-váltást a keretrendszer withLocale()-je
     * végzi (lásd fent), a küldés UTÁN vissza kell állnia az EREDETI
     * (kérés-szintű) locale-ra.
     */
    public function test_sending_a_notification_does_not_leak_the_recipients_locale_globally(): void
    {
        app()->setLocale('en');

        $user = User::factory()->create(['locale' => 'hu']);
        $user->notify(new VerifyEmailQueued('https://example.test/verify'));

        $this->assertSame('en', app()->getLocale());
    }

    public function test_user_notifications_are_dispatched_via_the_user_model_helpers(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $user->sendEmailVerificationNotification();
        $user->sendPasswordResetNotification('test-token');

        Notification::assertSentTo($user, VerifyEmailQueued::class);
        Notification::assertSentTo($user, ResetPasswordQueued::class);
    }

    /**
     * A ConfirmEmailChangeNotification egy AnonymousNotifiable-nek megy (az
     * ÚJ email-címre, lásd a notification osztály docblockját) - ott nincs
     * User::preferredLocale(), ezért a hívó oldal (AccountController::
     * updateEmail()) a fluent Notification::locale()-lel adja át a
     * user DB-ben tárolt nyelvét.
     */
    public function test_confirm_email_change_notification_renders_in_the_explicitly_set_locale(): void
    {
        $notification = (new ConfirmEmailChangeNotification('https://example.test/confirm', 'Teszt Elek'))
            ->locale('hu');

        $message = $this->withLocale(
            $notification->locale,
            fn () => $notification->toMail(null)->render()->toHtml(),
        );

        $this->assertStringContainsString('Új email-cím megerősítése', $message);
        $this->assertStringContainsString('Szia Teszt Elek!', $message);
    }

    public function test_email_changed_mail_shows_the_masked_new_address_and_the_support_link(): void
    {
        $notification = (new EmailChangedNotification('Teszt Elek', 'u***@example.com'))->locale('hu');

        $message = $this->withLocale($notification->locale, fn () => $notification->toMail(null)->render()->toHtml());

        $this->assertStringContainsString('Megváltozott az e-mail-címed', $message);
        $this->assertStringContainsString('u***@example.com', $message);
        $this->assertStringContainsString(route('support.report.index'), $message);
    }

    public function test_password_changed_mail_renders_in_the_users_locale_with_the_reset_link(): void
    {
        $user = User::factory()->create(['locale' => 'de']);

        $html = $this->renderMail(new PasswordChangedNotification(firstPassword: true), $user);

        $this->assertStringContainsString('Für Ihr Konto wurde ein Passwort festgelegt', $html);
        $this->assertStringContainsString(route('password.request'), $html);
    }

    public function test_account_suspended_mail_gives_the_reason_and_the_appeal_link(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $html = $this->renderMail(new AccountSuspendedNotification('Spam'), $user);

        $this->assertStringContainsString('az alábbi indokkal: Spam', $html);
        $this->assertStringContainsString(route('appeal.show'), $html);
    }

    public function test_appeal_decision_mail_tells_the_outcome_and_the_admin_response(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $approved = $this->renderMail(new AppealDecisionNotification(true, 'Tévedés volt.'), $user);
        $denied = $this->renderMail(new AppealDecisionNotification(false), $user);

        $this->assertStringContainsString('visszaállítottuk a hozzáférésedet', $approved);
        $this->assertStringContainsString('Tévedés volt.', $approved);
        $this->assertStringNotContainsString('visszaállítottuk a hozzáférésedet', $denied);
        $this->assertStringNotContainsString(__('mail-notifications.appeal_decision.admin_response_label', [], 'hu'), $denied);
    }

    public function test_report_outcome_mail_differs_for_a_dismissed_and_an_actioned_report(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $dismissed = $this->renderMail(new ReportOutcomeNotification(ReportStatus::Dismissed), $user);
        $actioned = $this->renderMail(new ReportOutcomeNotification(ReportStatus::Actioned), $user);

        $this->assertStringContainsString('nem találtunk szabályszegést', $dismissed);
        $this->assertStringContainsString('intézkedtünk az érintett felhasználóval szemben', $actioned);
    }

    public function test_payment_action_required_mail_links_to_the_payment_confirmation_page(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        $payment = new Payment(PaymentIntent::constructFrom(['id' => 'pi_test_3ds', 'amount' => 499000, 'currency' => 'huf']));

        $html = $this->renderMail(new PaymentActionRequiredNotification($payment), $user);

        $this->assertStringContainsString(route('cashier.payment', 'pi_test_3ds'), $html);
        $this->assertStringContainsString('3D Secure', $html);
    }

    public function test_login_link_mail_contains_the_link_and_its_validity_in_the_users_locale(): void
    {
        $user = User::factory()->create(['name' => 'Teszt Elek', 'locale' => 'de']);

        $html = $this->renderMail(new LoginLinkNotification('https://example.test/login/link/abc123', 15), $user);

        $this->assertStringContainsString('Hallo Teszt Elek!', $html);
        $this->assertStringContainsString('https://example.test/login/link/abc123', $html);
        $this->assertStringContainsString('Der Link ist 15 Minuten gültig', $html);
    }

    /**
     * A név a user által szabadon megadott szöveg, és ez a levél bárkinek
     * kiküldhető (a belépő linket email-cím alapján lehet kérni).
     */
    public function test_login_link_mail_escapes_the_users_name(): void
    {
        $user = User::factory()->create(['name' => '<script>alert(1)</script>', 'locale' => 'hu']);

        $html = $this->renderMail(new LoginLinkNotification('https://example.test/login/link/abc123', 15), $user);

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_mfa_code_mail_contains_the_code_and_its_validity(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Anna', 'locale' => 'hu']);

        $html = $this->renderMail(new MfaEmailCodeNotification('482913', 10), $admin);

        $this->assertStringContainsString('Szia Admin Anna!', $html);
        $this->assertStringContainsString('482913', $html);
        $this->assertStringContainsString('A kód 10 percig érvényes', $html);
    }

    public function test_identity_confirmation_code_mail_contains_the_code_and_its_validity_in_the_users_locale(): void
    {
        $user = User::factory()->withoutPassword()->create(['name' => 'Teszt Elek', 'locale' => 'es']);

        $html = $this->renderMail(new IdentityConfirmationCodeNotification('739104', 10), $user);

        $this->assertStringContainsString('¡Hola, Teszt Elek!', $html);
        $this->assertStringContainsString('739104', $html);
        $this->assertStringContainsString('El código es válido durante 10 minutos', $html);
    }

    private function renderMail(object $notification, User $user): string
    {
        return $this->withLocale($user->preferredLocale(), fn () => $notification->toMail($user)->render()->toHtml());
    }
}
