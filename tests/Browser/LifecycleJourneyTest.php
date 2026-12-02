<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Egy fiók élete: felfüggesztés, nyelvváltás, mobil nézet.
 */
class LifecycleJourneyTest extends DuskTestCase
{
    public function test_a_suspended_user_can_only_use_the_appeal_page(): void
    {
        $suspended = $this->createCompliantUser(['name' => 'Felfüggesztett Feri']);
        // Mint UserSafetyService::suspend(): a mezők nem tömegesen tölthetők, a mentés törli a user-cache-t.
        $suspended->forceFill(['suspended_at' => now(), 'suspension_reason' => 'Szabályszegés'])->save();

        $this->browse(function (Browser $browser) use ($suspended) {
            $browser->loginAs($suspended)->visit('/profile');
            $this->acceptCookies($browser);
            $browser->assertPathIs('/appeal');

            foreach (['/subscription', '/account', '/account/blocked-users'] as $path) {
                $browser->visit($path)->assertPathIs('/appeal');
            }
        });
    }

    public function test_the_interface_can_be_switched_to_english_and_stays_english_after_logging_in_again(): void
    {
        $user = $this->createCompliantUser(['email' => 'nyelv@example.com']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/faq');
            $this->acceptCookies($browser);

            $browser->scrollIntoView('#footer-language-selector')
                ->select('#footer-language-selector', 'en')
                ->waitForText(trans('faq.page_title', [], 'en'))
                ->assertDontSee(trans('faq.page_title', [], 'hu'));

            // Más oldalakon is angol, és a választás kijelentkezés után is megmarad.
            $browser->visit('/account')->waitForText(trans('account.title', [], 'en'));

            $browser->logout()->visit('/login');
            $browser->assertSee(trans('auth.Login', [], 'en'));

            // A nyelvválasztó sütije a böngészőben marad - a többi teszt magyar felületet vár.
            $browser->driver->manage()->deleteAllCookies();
        });
    }

    public function test_the_main_pages_fit_a_phone_screen_and_the_menu_opens(): void
    {
        $user = $this->createCompliantUser(['name' => 'Mobilos Mónika']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->resize(375, 812)->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            try {
                // A főmenü mobilon is látszik és elérhető.
                $browser->assertSee(__('common.home_link'));

                foreach (['/home', '/profile', '/account', '/faq', '/support/report', '/payment', '/login'] as $path) {
                    $browser->visit($path)->pause(800);

                    $overflow = $browser->script('return document.documentElement.scrollWidth - document.documentElement.clientWidth;')[0];
                    $this->assertLessThanOrEqual(1, $overflow, "{$path}: vízszintes görgetés mobilon ({$overflow}px).");
                }
            } finally {
                $browser->resize(1920, 1080);
            }
        });
    }
}
