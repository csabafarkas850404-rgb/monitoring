<?php

namespace Tests\Browser;

use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Csak a "kérj egy visszaállító linket" lépést teszteli - a tényleges,
 * emailben kapott linkre kattintást NEM (a MAIL_MAILER=array driver mellett
 * az elküldött email csak ugyanannak a PHP-processznek a memóriájában
 * létezik, ami elküldte - a Dusk teszt-processz és a böngésző mögötti valós
 * webszerver-processz KÜLÖN process, tehát a teszt nem tudná onnan
 * kiolvasni a linket).
 */
class PasswordResetRequestTest extends DuskTestCase
{
    public function test_a_user_can_request_a_password_reset_link(): void
    {
        $user = User::factory()->create(['email' => 'dusk-forgot@example.com']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->visit('/password/reset');
            $this->acceptCookies($browser);

            $browser->type('email', $user->email)
                ->press(__('auth.send_password_reset_link'))
                ->waitForText(__('passwords.sent'))
                ->assertPathIs('/password/reset');
        });
    }

    public function test_an_unknown_email_shows_a_validation_error(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/password/reset');
            $this->acceptCookies($browser);

            $browser->type('email', 'nincs-ilyen-user@example.com')
                ->press(__('auth.send_password_reset_link'))
                ->waitForText(__('passwords.user'))
                ->assertPathIs('/password/reset');
        });
    }
}
