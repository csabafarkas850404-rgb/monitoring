<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\LoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Egy friss, explicit belépés password.confirm megerősítésnek számít (lásd
 * App\Listeners\ConfirmIdentityOnFreshLogin) - a "remember me" cookie-s
 * visszaléptetés és az admin átjelentkezése viszont nem.
 */
class FreshLoginConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'auth.password_confirmed_at';

    public function test_a_password_login_counts_as_a_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/home');

        $this->assertEqualsWithDelta(time(), session(self::KEY), 5);
        $this->get(route('account.edit'))->assertOk();
    }

    public function test_a_login_link_login_counts_as_a_confirmation_for_a_passwordless_account(): void
    {
        Notification::fake();
        $user = User::factory()->withoutPassword()->create();
        $this->post('/login/link', ['email' => $user->email]);
        $url = null;
        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) use (&$url): bool {
            $url = $notification->url;

            return true;
        });

        $this->post($url)->assertRedirect('/home');

        $this->assertEqualsWithDelta(time(), session(self::KEY), 5);
    }

    public function test_a_failed_login_does_not_set_the_confirmation(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        $this->assertNull(session(self::KEY));
    }

    /**
     * A "remember me" cookie-ból visszaléptetett session nem friss
     * azonosítás: ellopott süti esetén sem kaphat megerősítést.
     */
    public function test_a_remember_cookie_login_does_not_count_as_a_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
        $rememberCookie = collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
        $this->assertNotNull($rememberCookie);

        // Új böngésző-munkamenet: nincs session, csak a tartós süti.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withUnencryptedCookie($rememberCookie->getName(), $rememberCookie->getValue())->get('/home')->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(self::KEY));
    }

    public function test_impersonating_a_user_does_not_carry_the_confirmation_over(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->withSession([self::KEY => time()])->post("/admin/users/{$target->id}/impersonate");

        $this->assertAuthenticatedAs($target);
        $this->assertSame($admin->id, session('impersonator_id'));
        $this->assertNull(session(self::KEY));
    }

    public function test_stopping_the_impersonation_does_not_leave_a_confirmation_behind(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");
        $this->post('/impersonate/stop');

        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session(self::KEY));
    }
}
