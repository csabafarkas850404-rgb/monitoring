<?php

namespace Tests\Browser;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Egy fiók élete és annak hatása a többiekre: törlés, felfüggesztés, értesítések
 * kezelése, nyelvváltás, mobil nézet, helyzetmegosztás kikapcsolása.
 */
class LifecycleJourneyTest extends DuskTestCase
{
    public function test_when_someone_deletes_their_account_their_match_and_profile_disappear_for_others(): void
    {
        $leaver = $this->person('Távozó Tamás', Gender::Male);
        $stayer = $this->person('Maradó Mária', Gender::Female);
        app(MatchesService::class)->createMatch($stayer->id, $leaver->id);
        app(ChatService::class)->sendMessage($leaver->id, $stayer->id, 'Szia, Mária!');

        // A távozó törli a fiókját.
        $this->browse(function (Browser $browser) use ($leaver) {
            $browser->loginAs($leaver)->visit('/password/confirm');
            $this->acceptCookies($browser);
            $browser->type('password', 'password')
                ->press(__('validation.attributes.password_confirmation'))
                ->waitForLocation('/home');

            $browser->visit('/account')
                ->scrollIntoView('[data-bs-target="#delete-account-modal"]');

            // A Bootstrap data-api csak az oldal teljes betöltése után kapcsol - addig újrapróbáljuk a kattintást.
            $browser->waitUsing(10, 500, function () use ($browser) {
                $browser->click('[data-bs-target="#delete-account-modal"]')->pause(400);

                return (bool) $browser->script("return document.getElementById('delete-account-modal').classList.contains('show');")[0];
            }, 'A fiók-törlés modál nem nyílt meg.');

            $browser->pause(800)
                ->within('#delete-account-modal', fn (Browser $modal) => $modal->check('acknowledge_deletion')->click('.modal-footer button[type="submit"]'))
                ->waitForLocation('/login');
        });

        $this->assertSoftDeleted('users', ['id' => $leaver->id]);

        // A maradónál a match és a beszélgetés is eltűnik, a távozó nem jelenik meg sehol.
        $this->browse(function (Browser $browser) use ($stayer, $leaver) {
            $browser->loginAs($stayer)->visit('/matches');
            $this->acceptCookies($browser);
            $browser->waitForText(__('matches.empty_state'))->assertDontSee('Távozó Tamás');

            $browser->visit('/chat');
            $browser->pause(1500)->assertDontSee('Távozó Tamás');

            $browser->visit('/chat?user='.$leaver->id)->pause(1500)->assertDontSee('Szia, Mária!');

            $browser->visit('/discover')->pause(2000)->assertDontSee('Távozó Tamás');
        });

        $this->assertNull(DynamoUserMatch::find(['user_id' => $stayer->id, 'matched_user_id' => $leaver->id]));

        // A törölt fiókba nem lehet belépni.
        $this->browse(function (Browser $browser) use ($leaver) {
            $browser->logout()->visit('/login');
            $this->acceptCookies($browser);
            $browser->type('email', $leaver->email)
                ->type('password', 'password')
                ->press(__('auth.Login'))
                ->waitForText(__('auth.failed'))
                ->assertGuest();
        });
    }

    public function test_a_suspended_user_can_only_use_the_appeal_page(): void
    {
        $suspended = $this->person('Felfüggesztett Feri', Gender::Male);
        // Mint UserSafetyService::suspend(): a mezők nem tömegesen tölthetők, a mentés törli a user-cache-t.
        $suspended->forceFill(['suspended_at' => now(), 'suspension_reason' => 'Szabályszegés'])->save();

        $this->browse(function (Browser $browser) use ($suspended) {
            $browser->loginAs($suspended)->visit('/matches');
            $this->acceptCookies($browser);
            $browser->assertPathIs('/appeal');

            foreach (['/discover', '/chat', '/profile', '/account/blocked-users'] as $path) {
                $browser->visit($path)->assertPathIs('/appeal');
            }
        });
    }

    public function test_a_suspended_person_is_not_shown_to_others(): void
    {
        $suspended = $this->person('Felfüggesztett Feri', Gender::Male);
        $viewer = $this->person('Néző Nikolett', Gender::Female);
        $this->person('Szabad Szilárd', Gender::Male);
        app(MatchesService::class)->createMatch($viewer->id, $suspended->id);
        $suspended->forceFill(['suspended_at' => now(), 'suspension_reason' => 'Szabályszegés'])->save();

        $this->browse(function (Browser $browser) use ($viewer, $suspended) {
            $browser->loginAs($viewer)->visit('/discover');
            $this->acceptCookies($browser);

            $browser->waitFor('.discover-card')
                ->assertSeeIn('.discover-card', 'Szabad Szilárd')
                ->assertDontSee('Felfüggesztett Feri');

            // A már meglévő match sem látszik a matchek között és a chatben, és nem is lehet neki írni.
            $browser->visit('/matches')->waitForText(__('matches.empty_state'))->assertDontSee('Felfüggesztett Feri');
            $browser->visit('/chat')->pause(1500)->assertDontSee('Felfüggesztett Feri');
            $browser->visit('/chat?user='.$suspended->id)->pause(1500)->assertMissing('#chat-composer:not(.d-none)');

            $status = $browser->driver->executeAsyncScript(
                'var done = arguments[arguments.length - 1]; fetch("/chat/'.$suspended->id.'/messages", {method: "POST", headers: {"Content-Type": "application/json", "Accept": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content}, body: JSON.stringify({body: "Még itt vagy?"})}).then(function (r) { done(r.status); });'
            );
            $this->assertSame(403, $status);
        });

        $this->assertNotContains('Még itt vagy?', DynamoMessage::all()->pluck('body')->all());
    }

    public function test_the_notification_bell_lists_a_new_match_and_opens_it(): void
    {
        $user = $this->person('Harangozó Hajni', Gender::Female);
        $partner = $this->person('Új Match Miklós', Gender::Male);
        app(MatchesService::class)->createMatch($partner->id, $user->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);
            $browser->script('localStorage.clear();');
            $browser->refresh();

            $browser->waitUsing(10, 250, fn () => (bool) $browser->script("return !document.getElementById('notifications-unread-badge').classList.contains('d-none');")[0], 'Nem jelent meg az olvasatlan jelvény.');
            $this->assertSame('1', trim($browser->script("return document.getElementById('notifications-unread-badge').textContent;")[0]));

            $browser->click('#notificationsDropdown')
                ->waitFor('.notifications-dropdown-item--unread', 15)
                ->waitForTextIn('.notifications-dropdown-menu', __('notifications.new_match_title'), 15)
                ->assertSeeIn('.notifications-dropdown-menu', __('notifications.new_match_title'))
                ->assertSeeIn('.notifications-dropdown-menu', 'Új Match Miklós');

            $browser->click('.notifications-dropdown-item--unread')
                ->waitForLocation('/matches')
                ->waitFor('.match-card')
                ->assertSeeIn('.match-card', 'Új Match Miklós')
                ->assertSeeIn('.match-card .match-card__badge', __('matches.new_badge'));

            // A matchek megnyitása elolvasottnak jelöli az értesítést.
            $browser->script('localStorage.clear();');
            $browser->refresh()->waitFor('.match-card')->pause(1500);
            $this->assertTrue((bool) $browser->script("return document.getElementById('notifications-unread-badge').classList.contains('d-none');")[0]);

            // Oldalváltás közben megszakított naplóküldés nem hiba (lásd layouts/app.blade.php flushLogs).
            $errors = array_filter($this->javascriptErrors($browser), fn (string $message) => ! str_contains($message, 'Failed to send logs'));
            $this->assertSame([], array_values($errors));
        });
    }

    public function test_a_new_notification_appears_on_the_bell_without_reloading_the_page(): void
    {
        $user = $this->person('Várakozó Vera', Gender::Female);
        $partner = $this->person('Késő Károly', Gender::Male);

        $this->browse(function (Browser $browser) use ($user, $partner) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);
            $browser->pause(1500);
            $this->assertTrue((bool) $browser->script("return document.getElementById('notifications-unread-badge').classList.contains('d-none');")[0]);

            // Az oldal nyitva marad, közben megérkezik egy értesítés (match).
            app(MatchesService::class)->createMatch($partner->id, $user->id);

            // Élő (websocket) kapcsolat nélkül a pollozás hozza (30 mp-enként).
            $browser->waitUsing(50, 1000, fn () => (bool) $browser->script("return !document.getElementById('notifications-unread-badge').classList.contains('d-none');")[0], 'A harang jelvénye nem frissült az oldal újratöltése nélkül.');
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
            $browser->visit('/matches')->waitForText(trans('matches.empty_state', [], 'en'));
            $browser->visit('/account')->waitForText(trans('account.title', [], 'en'));

            $browser->logout()->visit('/login');
            $browser->assertSee(trans('auth.Login', [], 'en'));

            // A nyelvválasztó sütije a böngészőben marad - a többi teszt magyar felületet vár.
            $browser->driver->manage()->deleteAllCookies();
        });
    }

    public function test_the_main_pages_fit_a_phone_screen_and_the_menu_opens(): void
    {
        $user = $this->person('Mobilos Mónika', Gender::Female);
        $partner = $this->person('Mobil Márk', Gender::Male);
        app(MatchesService::class)->createMatch($partner->id, $user->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->resize(375, 812)->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            try {
                // A főmenü mobilon is látszik és elérhető.
                $browser->assertSee(__('matches.nav_label'));

                foreach (['/home', '/discover', '/matches', '/chat', '/profile', '/account', '/faq', '/support/report', '/payment', '/login'] as $path) {
                    $browser->visit($path)->pause(800);

                    $overflow = $browser->script('return document.documentElement.scrollWidth - document.documentElement.clientWidth;')[0];
                    $this->assertLessThanOrEqual(1, $overflow, "{$path}: vízszintes görgetés mobilon ({$overflow}px).");
                }
            } finally {
                $browser->resize(1920, 1080);
            }
        });
    }

    public function test_switching_off_location_sharing_removes_the_user_from_discover(): void
    {
        $user = $this->person('Rejtőzködő Réka', Gender::Female);
        $viewer = $this->person('Néző Nándor', Gender::Male);

        $this->browse(function (Browser $browser) use ($user, $viewer) {
            $browser->loginAs($viewer)->visit('/discover');
            $this->acceptCookies($browser);
            $browser->waitFor('.discover-card')->assertSeeIn('.discover-card', 'Rejtőzködő Réka');

            // A helyzetmegosztás kikapcsolása (a kapcsoló ezt a végpontot hívja).
            $browser->loginAs($user)->visit('/home');
            $status = $browser->driver->executeAsyncScript(
                'var done = arguments[arguments.length - 1]; fetch("/account/location-sharing", {method: "PATCH", headers: {"Content-Type": "application/json", "Accept": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content}, body: JSON.stringify({enabled: false})}).then(function (r) { done(r.status); });'
            );
            $this->assertSame(200, $status);

            $browser->loginAs($viewer)->visit('/discover')->pause(2500)->assertDontSee('Rejtőzködő Réka');
        });

        $this->assertSame(0, UserLocation::where('user_id', $user->id)->count());
    }

    private function person(string $name, Gender $gender): User
    {
        $user = $this->createCompliantUser(['name' => $name]);
        $user->profile->update(['gender' => $gender, 'looking_for' => LookingFor::Both]);
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);

        return $user;
    }
}
