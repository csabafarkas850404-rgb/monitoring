<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class RegisterTest extends DuskTestCase
{
    /**
     * A `?country_code=HU` közvetlenül a query stringben - ugyanazt éri el,
     * mint az országválasztó legördülő kiválasztása (ami egy oldal-újratöltő
     * redirectet csinál ugyanerre az URL-re, lásd
     * resources/views/legal-compliance/components/country-selector.blade.php),
     * csak eggyel kevesebb lépés.
     */
    public function test_a_user_can_register_with_valid_data(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/register?country_code=HU');
            $this->acceptCookies($browser);

            $browser->type('email', 'dusk-reg-1@example.com')
                ->type('password', 'Teszt-Jelszo123!')
                ->type('password_confirmation', 'Teszt-Jelszo123!')
                ->check('terms')
                ->press(__('auth.Register'))
                // A friss regisztráció email címe még nincs igazolva, ezért az
                // email-igazolás oldalra érkezik (az onboarding csak utána jön).
                ->waitForLocation('/email/verify')
                // Nem assertAuthenticated(): a Dusk /_dusk/user segédútvonala
                // is a globális "web" middleware-ek mögött van, így a még
                // hiányos profilú usert az EnsureProfileIsComplete arról is az
                // onboardingra irányítaná - a bejelentkezett állapotot ezért a
                // fejléc felhasználói menüje mutatja (a becenév helyén addig az
                // e-mail-cím helyi része áll).
                ->assertSeeIn('nav', 'dusk-reg-1');
        });

        $this->assertDatabaseHas('users', ['email' => 'dusk-reg-1@example.com']);
    }

    /**
     * A becenevet, a születési dátumot és a nemet az onboarding kéri (lásd
     * Tests\Browser\OnboardingTest), nem a regisztrációs űrlap.
     */
    public function test_the_register_form_does_not_ask_for_name_birthdate_or_gender(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/register?country_code=HU');
            $this->acceptCookies($browser);

            $browser->assertPresent('input[name="email"]')
                ->assertMissing('input[name="name"]')
                ->assertMissing('input[name="birthdate"]')
                ->assertMissing('input[name="gender"]');
        });
    }
}
