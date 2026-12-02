<?php

namespace Tests\Browser;

use App\Services\PaymentRecordService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A valós user nem URL-t gépel, hanem a menüből/linkekről lépeget - ez az
 * oldal Turbo Drive-os navigáció, ami nem lő DOMContentLoaded eseményt. Az
 * oldal-specifikus JS-eknek ilyenkor is el kell indulniuk.
 */
class TurboNavigationTest extends DuskTestCase
{
    public function test_the_support_report_page_works_again_after_a_ticket_was_sent(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/faq');
            $this->acceptCookies($browser);

            $browser->scrollIntoView('footer a[href$="/support/report"]')
                ->click('footer a[href$="/support/report"]')
                ->waitForLocation('/support/report')
                ->waitFor('#support-category')
                ->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)')
                ->type('body', 'Első bejelentés.')
                ->press(__('support.report.ticket_submit'))
                ->waitForText(__('support.report.submitted'));

            // A beküldés utáni oldalon a választó újra használható - akár újabb bejelentéshez.
            $browser->waitUsing(5, 250, fn () => (int) $browser->script("return document.querySelectorAll('#support-category option').length;")[0] > 1, 'A kategória-választó üres maradt a bejelentés elküldése után.');
            $browser->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)');

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }

    public function test_the_payment_detail_page_loads_its_details_after_clicking_a_history_row(): void
    {
        $user = $this->createCompliantUser();
        app(PaymentRecordService::class)->log($user->id, 'subscription', 'succeeded', ['amount' => 1990, 'currency' => 'huf']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/payment/history');
            $this->acceptCookies($browser);

            $browser->waitFor('a[href*="/payment/history/"]')
                ->click('a[href*="/payment/history/"]')
                ->waitForText(__('payment.details.title'))
                ->waitForText(__('payment.status_labels.succeeded'));

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }
}
