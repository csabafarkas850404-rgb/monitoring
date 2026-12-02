<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Notifications\EmailChangedNotification;
use App\Services\LoginLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Az email-cím módosítása (App\Http\Controllers\AccountController::
 * updateEmail()/confirmEmail()/cancelPendingEmail()) - fiókátvétel
 * szempontjából érzékeny: a cím csak az ÚJ postafiókba küldött, aláírt és
 * lejáró linkkel cserélhető le, és csak a saját fiókban.
 */
class AccountEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPassword(): User
    {
        return User::factory()->create([
            'email' => 'regi@example.com',
            'password' => Hash::make('Jelszo123!'),
        ]);
    }

    /**
     * A módosítás kérése, ahogy a user teszi - a visszaadott URL az, ami az
     * új címre küldött emailben van.
     */
    private function requestEmailChange(User $user, string $newEmail): string
    {
        Notification::fake();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/email', [
                'email' => $newEmail,
                'email_confirmation' => $newEmail,
                'current_password' => 'Jelszo123!',
            ]);

        $confirmationUrl = null;
        Notification::assertSentOnDemand(
            ConfirmEmailChangeNotification::class,
            function (ConfirmEmailChangeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($newEmail, &$confirmationUrl) {
                $confirmationUrl = $notification->confirmationUrl;

                return $notifiable->routes['mail'] === $newEmail;
            },
        );

        return $confirmationUrl;
    }

    public function test_a_disposable_email_address_is_rejected(): void
    {
        Notification::fake();
        $user = $this->userWithPassword();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/email', [
                'email' => 'eldobhato@mailinator.com',
                'email_confirmation' => 'eldobhato@mailinator.com',
                'current_password' => 'Jelszo123!',
            ])
            ->assertSessionHasErrors(['email' => __('auth.disposable_email')]);

        $this->assertNull($user->refresh()->pending_email);
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->patch('/account/email', [])->assertRedirect(route('login'));
    }

    public function test_requesting_a_change_without_a_recent_password_confirmation_redirects_to_the_confirmation_page(): void
    {
        Notification::fake();
        $user = $this->userWithPassword();

        $response = $this->actingAs($user)->patch('/account/email', [
            'email' => 'uj@example.com',
            'email_confirmation' => 'uj@example.com',
            'current_password' => 'Jelszo123!',
        ]);

        $response->assertRedirect(route('password.confirm'));
        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_requesting_a_change_keeps_the_current_email_and_sends_the_confirmation_link_to_the_new_address(): void
    {
        $user = $this->userWithPassword();

        $this->requestEmailChange($user, 'uj@example.com');

        $user->refresh();
        $this->assertSame('regi@example.com', $user->email);
        $this->assertSame('uj@example.com', $user->pending_email);
    }

    public function test_requesting_a_change_with_a_wrong_current_password_is_rejected(): void
    {
        Notification::fake();
        $user = $this->userWithPassword();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('account.edit'))
            ->patch('/account/email', [
                'email' => 'uj@example.com',
                'email_confirmation' => 'uj@example.com',
                'current_password' => 'RosszJelszo1!',
            ]);

        $response->assertSessionHasErrors('current_password');
        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_requesting_a_change_to_an_address_of_another_account_is_rejected(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'foglalt@example.com']);
        $user = $this->userWithPassword();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('account.edit'))
            ->patch('/account/email', [
                'email' => 'foglalt@example.com',
                'email_confirmation' => 'foglalt@example.com',
                'current_password' => 'Jelszo123!',
            ]);

        $response->assertSessionHasErrors('email');
        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_the_confirmation_link_replaces_the_email_and_marks_it_verified(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');

        $response = $this->actingAs($user)->get($confirmationUrl);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('success', __('account.email_changed'));
        $user->refresh();
        $this->assertSame('uj@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_confirming_the_change_invalidates_an_outstanding_login_link(): void
    {
        Notification::fake();
        $user = $this->userWithPassword();
        app(LoginLinkService::class)->sendLink($user->email, $user);
        $tokenHash = Cache::get('login_link_user:'.$user->id);
        $this->assertNotNull($tokenHash);
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');

        $this->actingAs($user)->get($confirmationUrl);

        $this->assertNull(Cache::get('login_link:'.$tokenHash));
        $this->assertNull(Cache::get('login_link_user:'.$user->id));
    }

    /**
     * A régi cím tulajdonosa csak így tudhat a cseréről (pl. ha egy ellopott
     * sessionnel cserélték le) - az új címet csak maszkolva látja.
     */
    public function test_the_old_address_is_told_about_the_change(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');

        $this->actingAs($user)->get($confirmationUrl);

        Notification::assertSentOnDemand(
            EmailChangedNotification::class,
            fn (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'regi@example.com'
                && $notification->maskedNewEmail === 'u***@example.com',
        );
    }

    public function test_an_expired_confirmation_link_is_rejected(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');
        $this->travel(61)->minutes();

        $response = $this->actingAs($user)->get($confirmationUrl);

        $response->assertForbidden();
        $this->assertSame('regi@example.com', $user->fresh()->email);
    }

    public function test_a_tampered_confirmation_link_is_rejected(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');

        $response = $this->actingAs($user)->get(str_replace('signature=', 'signature=0', $confirmationUrl));

        $response->assertForbidden();
        $this->assertSame('regi@example.com', $user->fresh()->email);
    }

    public function test_another_logged_in_user_cannot_use_the_confirmation_link(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');
        $otherUser = User::factory()->create(['pending_email' => 'uj@example.com']);

        $response = $this->actingAs($otherUser)->get($confirmationUrl);

        $response->assertForbidden();
        $this->assertSame('regi@example.com', $user->fresh()->email);
        $this->assertNotSame('uj@example.com', $otherUser->fresh()->email);
    }

    public function test_a_link_for_an_earlier_requested_address_no_longer_works_after_a_new_request(): void
    {
        $user = $this->userWithPassword();
        $firstUrl = $this->requestEmailChange($user, 'elso@example.com');
        $this->requestEmailChange($user->fresh(), 'masodik@example.com');

        $response = $this->actingAs($user->fresh())->get($firstUrl);

        $response->assertForbidden();
        $user->refresh();
        $this->assertSame('regi@example.com', $user->email);
        $this->assertSame('masodik@example.com', $user->pending_email);
    }

    public function test_confirming_an_address_another_account_took_in_the_meantime_shows_an_error_and_drops_the_pending_change(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');
        User::factory()->create(['email' => 'uj@example.com']);

        $response = $this->actingAs($user->fresh())->get($confirmationUrl);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('error', __('account.email_change_taken'));
        $user->refresh();
        $this->assertSame('regi@example.com', $user->email);
        $this->assertNull($user->pending_email);
    }

    public function test_cancelling_the_pending_change_invalidates_the_confirmation_link(): void
    {
        $user = $this->userWithPassword();
        $confirmationUrl = $this->requestEmailChange($user, 'uj@example.com');

        $this->actingAs($user->fresh())->delete('/account/email/pending')
            ->assertRedirect(route('account.edit'));

        $this->assertNull($user->fresh()->pending_email);
        $this->actingAs($user->fresh())->get($confirmationUrl)->assertForbidden();
        $this->assertSame('regi@example.com', $user->fresh()->email);
    }

    public function test_a_user_without_a_password_can_request_a_change_without_a_current_password(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create(['email' => 'regi@example.com']);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/email', [
                'email' => 'uj@example.com',
                'email_confirmation' => 'uj@example.com',
            ]);

        $response->assertRedirect(route('account.edit'));
        $this->assertSame('uj@example.com', $user->fresh()->pending_email);
        Notification::assertSentOnDemand(ConfirmEmailChangeNotification::class);
    }
}
