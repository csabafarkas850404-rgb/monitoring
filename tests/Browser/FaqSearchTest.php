<?php

namespace Tests\Browser;

use Database\Seeders\FaqSeeder;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A GYIK oldal kliensoldali keresője és kategória-navigációja
 * (resources/js/faq.js) - a szűrés JS-ben fut, feature-teszt nem látja.
 * A böngésző magyar (lásd DuskTestCase::driver()), ezért a magyar
 * seed-szövegekre keresünk.
 */
class FaqSearchTest extends DuskTestCase
{
    public function test_search_ignores_accents_and_hides_the_non_matching_questions(): void
    {
        $this->seed(FaqSeeder::class);

        $this->browse(function (Browser $browser) {
            $browser->visit('/faq');
            $this->acceptCookies($browser);

            $browser->type('#faq-search', 'jelszo visszaallito')
                ->waitForText('Nem jön meg a jelszó-visszaállító e-mail. Mit tegyek?')
                ->assertDontSee('Mire való ez az oldal?');

            $browser->type('#faq-search', 'xyzqwv')
                ->waitForText(__('faq.search_no_results', [], 'hu'));

            $browser->clear('#faq-search')->keys('#faq-search', ' ', '{backspace}')
                ->waitUntilMissingText(__('faq.search_no_results', [], 'hu'))
                ->assertSee('Általános tudnivalók');
        });
    }

    public function test_a_topic_button_opens_its_category(): void
    {
        $this->seed(FaqSeeder::class);

        $this->browse(function (Browser $browser) {
            $browser->visit('/faq');
            $this->acceptCookies($browser);

            $browser->assertDontSee('Milyen módokon tudok belépni?')
                ->click('[data-faq-jump="login"]')
                ->waitForText('Milyen módokon tudok belépni?');
        });
    }
}
