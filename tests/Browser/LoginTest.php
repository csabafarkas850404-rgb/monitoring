<?php

namespace Tests\Browser;

use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LoginTest extends DuskTestCase
{
    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        // Lásd DuskTestCase::createCompliantUser() docblockja - enélkül a
        // globális EnsureLegalCompliance middleware a region-check/
        // checkpoint oldalra irányítaná a usert a /home helyett, ami ennek
        // a tesztnek (ami a login-formot vizsgálja) nem a tárgya.
        $user = $this->createCompliantUser(['email' => 'login-teszt@example.com']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->visit('/login');
            $this->acceptCookies($browser);

            $browser->type('email', $user->email)
                ->type('password', 'password')
                ->press(__('auth.Login'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);
        });
    }

    public function test_invalid_credentials_show_an_error_and_do_not_log_in(): void
    {
        User::factory()->create(['email' => 'login-teszt2@example.com']);

        $this->browse(function (Browser $browser) {
            $browser->visit('/login');
            $this->acceptCookies($browser);

            $browser->type('email', 'login-teszt2@example.com')
                ->type('password', 'wrong-password')
                ->press(__('auth.Login'))
                ->waitForText(__('auth.failed'))
                ->assertPathIs('/login')
                ->assertGuest();
        });
    }
}
