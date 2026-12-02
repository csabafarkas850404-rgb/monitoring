<?php

namespace Tests\Browser;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\PaymentRecordService;
use App\Services\UserLocationService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * "Átfésülés": egy valós adatokkal feltöltött user (match, üzenet, értesítés,
 * ticket, fizetési előzmény) minden oldalát megnyitja, és minden oldalon
 * megkeresi a hibákat, amik egy emberi felhasználónak is szemet szúrnának:
 * szerverhiba (5xx), törött link, törött kép, JS-hiba, fel nem oldott
 * fordítási kulcs, "undefined"/"null"/"NaN" szövegek.
 */
class SiteSweepTest extends DuskTestCase
{
    /**
     * @var list<string>
     */
    private const array PAGES = [
        '/home', '/discover', '/matches', '/chat', '/profile', '/account', '/account/blocked-users',
        '/notifications', '/billing', '/billing/invoices', '/payment', '/payment/history', '/subscription',
        '/qr/invite/confirm', '/support/my-tickets', '/support/report', '/faq', '/impresszum',
        '/compliance', '/compliance/history', '/compliance/documents/privacy_policy', '/compliance/documents/terms',
    ];

    public function test_every_page_of_a_populated_user_is_free_of_visible_defects(): void
    {
        $user = $this->createCompliantUser(['name' => 'Átfésült Anna']);
        $user->profile->update(['gender' => Gender::Female, 'looking_for' => LookingFor::Both]);
        $partner = $this->createCompliantUser(['name' => 'Partner Péter']);
        $partner->profile->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Both]);
        $stranger = $this->createCompliantUser(['name' => 'Idegen Ivó']);
        $stranger->profile->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Both]);

        $locations = app(UserLocationService::class);
        $locations->recordLocation($user, 47.4979, 19.0402);
        $locations->recordLocation($stranger, 47.5, 19.05);

        app(MatchesService::class)->createMatch($partner->id, $user->id);
        app(ChatService::class)->sendMessage($partner->id, $user->id, 'Szia, itt vagyok!');
        app(PaymentRecordService::class)->log($user->id, 'subscription', 'succeeded', ['amount' => 1990, 'currency' => 'huf']);
        SupportTicket::create(['user_id' => $user->id, 'subject' => 'Kérdés', 'original_locale' => 'hu', 'original_body' => 'Segítsetek!', 'status' => 'open']);

        $defects = [];

        $this->browse(function (Browser $browser) use ($user, &$defects) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);
            $this->javascriptErrors($browser);

            foreach (self::PAGES as $path) {
                $browser->visit($path)->pause(1500);

                foreach ($this->pageDefects($browser, $path) as $defect) {
                    $defects[] = $defect;
                }
            }
        });

        $this->assertSame([], $defects, "Hibák az oldalakon:\n".implode("\n", $defects));
    }

    /**
     * @return list<string>
     */
    private function pageDefects(Browser $browser, string $path): array
    {
        $defects = [];
        $currentPath = parse_url($browser->driver->getCurrentURL(), PHP_URL_PATH);

        if ($currentPath !== $path) {
            $defects[] = "{$path}: átirányítva ide: {$currentPath}";
        }

        $text = $browser->text('');

        foreach (['Server Error', 'Whoops', 'Undefined variable', 'Call to undefined', 'SQLSTATE', '404 Not Found', 'Too Many Requests'] as $needle) {
            if (str_contains($text, $needle)) {
                $defects[] = "{$path}: hibaszöveg az oldalon: {$needle}";
            }
        }

        foreach ($browser->script("return Array.from(document.querySelectorAll('main, #main-content, body')[0].innerText.matchAll(/\\b(undefined|NaN|\\[object Object\\])\\b|\\b[a-z_]+\\.[a-z_]+\\.[a-z_.]+\\b/g)).map(function (m) { return m[0]; });")[0] as $token) {
            // Nyers fordítási kulcs (pl. "support.report.title") vagy JS-szemét a látható szövegben.
            if (! in_array($token, ['example.com', 'booker.hu', 'oninflo.hu'], true) && ! preg_match('/\.(com|hu|org|net|io|eu)$/', $token) && ! preg_match('/^\d/', $token)) {
                $defects[] = "{$path}: gyanús szöveg: {$token}";
            }
        }

        $broken = $browser->script("return Array.from(document.images).filter(function (i) { return i.complete && i.naturalWidth === 0 && i.getAttribute('src'); }).map(function (i) { return i.getAttribute('src'); });")[0];

        foreach ($broken as $src) {
            $defects[] = "{$path}: törött kép: {$src}";
        }

        foreach ($this->javascriptErrors($browser) as $message) {
            $defects[] = "{$path}: JS-hiba: ".substr($message, 0, 200);
        }

        // Minden belső link GET-tel elérhető (nem 4xx/5xx), kivéve a szándékosan állapot-változtatókat.
        $links = $browser->script("return Array.from(document.querySelectorAll('a[href]')).map(function (a) { return a.getAttribute('href'); }).filter(function (h) { return h && h.charAt(0) === '/' && h.charAt(1) !== '/'; });")[0];

        foreach (array_unique($links) as $href) {
            if (preg_match('#^/(logout|account/export/download|billing/invoices/.+/download|login/|subscription/portal|impersonate)#', $href)) {
                continue;
            }

            $status = $browser->driver->executeAsyncScript(
                'var done = arguments[arguments.length - 1]; fetch('.json_encode($href).', {credentials: "same-origin", redirect: "follow", headers: {"Accept": "text/html"}}).then(function (r) { done(r.status); }).catch(function () { done(0); });'
            );

            if ($status >= 400 || $status === 0) {
                $defects[] = "{$path}: törött link: {$href} ({$status})";
            }
        }

        return $defects;
    }
}
