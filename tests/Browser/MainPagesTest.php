<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Füstteszt: minden fő oldalon lefut-e a JS-bundle, hiba nélkül. A
 * 2026-09-25-i hibánál egy elavult build (fel nem oldott @hotwired/turbo
 * import) minden oldalon megállította a teljes JS-t - a szerveroldali
 * tesztek ezt nem látják, mert a HTML ilyenkor is hibátlanul renderel.
 */
class MainPagesTest extends DuskTestCase
{
    /**
     * @var list<string>
     */
    private const array PAGES = [
        '/home', '/notifications', '/account',
        '/profile', '/billing', '/billing/invoices', '/payment', '/payment/history', '/subscription',
        '/support/report', '/support/my-tickets', '/faq',
        '/impresszum', '/account/blocked-users', '/account/phone', '/payment/success', '/appeal',
        '/compliance', '/compliance/history',
        '/compliance/documents/privacy_policy', '/compliance/region-check', '/mfa/totp', '/password/confirm',
    ];

    public function test_every_main_page_runs_its_javascript_without_errors(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);
            $this->javascriptErrors($browser);

            foreach (self::PAGES as $path) {
                $browser->visit($path)->waitUntil(
                    "typeof window.Turbo === 'object' && typeof window.axios === 'function'",
                    10,
                    "A JS-bundle nem futott le a(z) {$path} oldalon.",
                );
                $browser->assertPathIs($path);

                $this->assertSame([], $this->javascriptErrors($browser), "JS-hiba a(z) {$path} oldalon.");
            }
        });
    }
}
