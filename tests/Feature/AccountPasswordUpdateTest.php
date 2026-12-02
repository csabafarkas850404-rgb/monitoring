<?php

namespace Tests\Feature;

use App\Listeners\RecordSessionLoginTime;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A jelszóváltás (App\Http\Controllers\AccountController::updatePassword())
 * eddig egyáltalán nem volt lefedve - a jelszó-erősség szabály
 * központosítása (App\Providers\AppServiceProvider::boot(), Password::
 * defaults()) kapcsán ez a teszt fedi le az alap útvonalat és az új
 * erősség-szabály tényleges érvényesülését.
 */
class AccountPasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->patch('/account/password', [])->assertRedirect(route('login'));
    }

    public function test_a_user_can_update_their_password_with_a_strong_new_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $response->assertRedirect(route('account.edit'));
        $this->assertTrue(Hash::check('NewPassword456!', $user->fresh()->password));
    }

    public function test_a_password_change_is_confirmed_to_the_account_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        Notification::assertSentTo($user, PasswordChangedNotification::class, fn (PasswordChangedNotification $notification) => $notification->firstPassword === false);
    }

    /**
     * Egy ellopott sessionnel beállított első jelszóval tartósan be lehetne
     * lépni - erről is levél megy.
     */
    public function test_setting_the_first_password_is_confirmed_to_the_account_email(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        Notification::assertSentTo($user, PasswordChangedNotification::class, fn (PasswordChangedNotification $notification) => $notification->firstPassword === true);
    }

    public function test_a_password_change_revokes_the_users_api_refresh_tokens(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);
        app(RefreshTokenService::class)->issue($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $this->assertDatabaseMissing('refresh_tokens', ['user_id' => $user->id]);
    }

    public function test_a_password_change_logs_out_the_other_web_sessions_but_keeps_the_current_one(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);

        $this->actingAs($user)
            ->withSession([
                'auth.password_confirmed_at' => time(),
                RecordSessionLoginTime::SESSION_KEY => now()->subHour()->getTimestamp(),
            ])
            ->patch('/account/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $this->assertTrue($user->fresh()->sessions_invalidated_at->equalTo(now()));
        $this->get('/account')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * Az első jelszó beállítása nem egy kiszivárgott jelszó cseréje - a
     * többi session marad.
     */
    public function test_setting_the_first_password_keeps_the_other_web_sessions(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $this->assertNull($user->fresh()->sessions_invalidated_at);
    }

    public function test_it_rejects_a_new_password_without_an_uppercase_letter(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'current_password' => 'OldPassword123',
                'password' => 'newpassword456',
                'password_confirmation' => 'newpassword456',
            ]);

        $response->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('OldPassword123', $user->fresh()->password));
    }

    public function test_it_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword123')]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'current_password' => 'WrongPassword123',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $response->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('OldPassword123', $user->fresh()->password));
    }

    /**
     * Jelszó nélküli fióknál (social, belépő link, telefon) ez az első jelszó
     * beállítása - jelenlegi jelszó nincs, az újra-azonosítást a
     * password.confirm oldal emailben küldött kóddal végzi.
     */
    public function test_a_user_without_a_password_can_set_one_without_a_current_password(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/password', [
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ]);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('success', __('account.password_set'));
        $this->assertTrue(Hash::check('NewPassword456!', $user->fresh()->password));
    }

    public function test_setting_the_first_password_needs_a_recent_identity_confirmation(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)->patch('/account/password', [
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ]);

        $response->assertRedirect(route('password.confirm'));
        $this->assertNull($user->fresh()->password);
    }
}
