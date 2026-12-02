<?php

namespace Tests\Browser;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\DynamoMessage;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Valós userek szemszögéből: kit mutat az oldal az ismerkedésnél (nem és
 * keresett nem, távolság, felfüggesztés, letiltás), és mit tehet a user, ha
 * valaki zavarja (leválasztás, letiltás, bejelentés, feloldás).
 */
class SafetyAndDiscoveryJourneyTest extends DuskTestCase
{
    private const float BUDAPEST_LAT = 47.4979;

    private const float BUDAPEST_LNG = 19.0402;

    public function test_discover_only_lists_people_who_fit_both_sides_preferences_and_are_nearby(): void
    {
        $viewer = $this->person('Néző Norbert', Gender::Male, LookingFor::Female);
        $this->person('Kölcsönös Kata', Gender::Female, LookingFor::Male);
        $this->person('Mindenkit Mari', Gender::Female, LookingFor::Both);
        $this->person('Csak Lányt Lilla', Gender::Female, LookingFor::Female);
        $this->person('Másik Mihály', Gender::Male, LookingFor::Both);
        $this->person('Távoli Tünde', Gender::Female, LookingFor::Male, 48.2082, 16.3738);
        $this->person('Felfüggesztett Fanni', Gender::Female, LookingFor::Male, suspended: true);

        $names = $this->discoverNames($viewer);

        $this->assertEqualsCanonicalizing(['Kölcsönös Kata', 'Mindenkit Mari'], $names);
    }

    public function test_blocked_people_disappear_from_discover_in_both_directions_and_return_after_unblocking(): void
    {
        $viewer = $this->person('Néző Nóra', Gender::Female, LookingFor::Male);
        $blockedByViewer = $this->person('Letiltott Levente', Gender::Male, LookingFor::Female);
        $blockerOfViewer = $this->person('Letiltó Laci', Gender::Male, LookingFor::Female);
        $this->person('Szabad Szabolcs', Gender::Male, LookingFor::Female);

        $safety = app(UserSafetyService::class);
        $safety->block($viewer->id, $blockedByViewer->id);
        $safety->block($blockerOfViewer->id, $viewer->id);

        $this->assertSame(['Szabad Szabolcs'], $this->discoverNames($viewer));

        $safety->unblock($viewer->id, $blockedByViewer->id);

        $this->assertEqualsCanonicalizing(['Letiltott Levente', 'Szabad Szabolcs'], $this->discoverNames($viewer));
    }

    public function test_already_liked_and_already_matched_people_are_not_offered_again(): void
    {
        $viewer = $this->person('Néző Nelli', Gender::Female, LookingFor::Male);
        $liked = $this->person('Lájkolt Laci', Gender::Male, LookingFor::Female);
        $matched = $this->person('Matchelt Misi', Gender::Male, LookingFor::Female);
        $this->person('Új Ottó', Gender::Male, LookingFor::Female);

        app(MatchesService::class)->likeUser($viewer, $liked->id);
        app(MatchesService::class)->createMatch($viewer->id, $matched->id);

        $this->assertSame(['Új Ottó'], $this->discoverNames($viewer));
    }

    public function test_a_user_can_block_a_match_from_the_card_menu_and_unblock_them_later(): void
    {
        $user = $this->person('Blokkoló Bea', Gender::Female, LookingFor::Male);
        $annoying = $this->person('Zavaró Zsolt', Gender::Male, LookingFor::Female);
        app(MatchesService::class)->createMatch($user->id, $annoying->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/matches');
            $this->acceptCookies($browser);

            $browser->waitFor('.match-card')
                ->click('.match-card__menu-btn')
                ->waitFor('.match-card [data-action="block"]')
                ->click('.match-card [data-action="block"]')
                ->waitFor('#matches-confirm-modal.show')
                ->assertSeeIn('#matches-confirm-body', 'Zavaró Zsolt')
                ->click('#matches-confirm-submit-btn')
                ->waitForText(__('matches.empty_state'));

            // A kártya belépő animációja (opacity) miatt a szöveg az első pillanatban még "rejtett": várunk rá.
            $browser->visit('/account/blocked-users')
                ->waitForText('Zavaró Zsolt');
        });

        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $user->id, 'blocked_id' => $annoying->id]);
        // A letiltással a match is megszűnik.
        $this->assertFalse(app(MatchesService::class)->getMatchedUserIds($user->id)->contains($annoying->id));

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account/blocked-users')
                ->press(__('account.blocked_users_unblock_button'))
                ->acceptDialog()
                ->waitForText(__('safety.unblocked'));
        });

        $this->assertDatabaseMissing('user_blocks', ['blocker_id' => $user->id]);
    }

    public function test_a_blocked_user_can_no_longer_message_the_blocker(): void
    {
        $blocker = $this->person('Blokkoló Bence', Gender::Male, LookingFor::Female);
        $blocked = $this->person('Letiltott Lola', Gender::Female, LookingFor::Male);
        app(MatchesService::class)->createMatch($blocker->id, $blocked->id);
        app(ChatService::class)->sendMessage($blocked->id, $blocker->id, 'Szia!');
        app(UserSafetyService::class)->block($blocker->id, $blocked->id);

        $this->browse(function (Browser $browser) use ($blocked, $blocker) {
            $browser->loginAs($blocked)->visit('/chat?user='.$blocker->id);
            $this->acceptCookies($browser);

            // Üzenetet küldeni a chat-felületen már nem lehet.
            $browser->pause(2000)->assertMissing('#chat-history .chat-bubble-row.is-own');
            $status = $browser->script(
                "return fetch('/chat/{$blocker->id}/messages', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,'X-Requested-With':'XMLHttpRequest'}, body: JSON.stringify({body:'Még egy üzenet'})}).then(r => r.status);"
            );
            $this->assertContains($status[0], [403, 404, 422]);
        });

        $this->assertNotContains('Még egy üzenet', DynamoMessage::all()->pluck('body')->all());
    }

    public function test_a_user_can_report_a_match_from_the_card_menu(): void
    {
        $user = $this->person('Bejelentő Barbi', Gender::Female, LookingFor::Male);
        $reported = $this->person('Bejelentett Béla', Gender::Male, LookingFor::Female);
        app(MatchesService::class)->createMatch($user->id, $reported->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/matches');
            $this->acceptCookies($browser);

            $browser->waitFor('.match-card')
                ->click('.match-card__menu-btn')
                ->waitFor('.match-card [data-action="report"]')
                ->click('.match-card [data-action="report"]')
                ->waitFor('#matches-report-modal.show')
                ->select('#matches-report-reason', 'harassment')
                ->type('#matches-report-description', 'Sértő üzeneteket írt.')
                ->click('#matches-report-submit-btn')
                ->waitForDialog()
                ->acceptDialog();

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertDatabaseHas('user_reports', [
            'reporter_id' => $user->id,
            'reported_user_id' => $reported->id,
            'reason' => 'harassment',
        ]);
    }

    /**
     * Egy kész profilú, adott nemű és keresett nemű user helyzettel.
     */
    private function person(string $name, Gender $gender, LookingFor $lookingFor, float $lat = self::BUDAPEST_LAT, float $lng = self::BUDAPEST_LNG, bool $suspended = false): User
    {
        $user = $this->createCompliantUser(['name' => $name, 'suspended_at' => $suspended ? now() : null]);
        $user->profile->update(['gender' => $gender, 'looking_for' => $lookingFor]);
        app(UserLocationService::class)->recordLocation($user, $lat, $lng);

        return $user;
    }

    /**
     * @return list<string> a /discover oldalon megjelenő kártyák nevei
     */
    private function discoverNames(User $viewer): array
    {
        $names = [];

        $this->browse(function (Browser $browser) use ($viewer, &$names) {
            $browser->loginAs($viewer)->visit('/discover');
            $this->acceptCookies($browser);

            $browser->waitUsing(10, 250, fn () => (bool) $browser->script("return document.querySelector('.discover-card') !== null || document.body.innerText.includes(".json_encode(__('discover.empty_state')).');')[0]);

            $names = $browser->script("return Array.from(document.querySelectorAll('.discover-card')).map(function (card) { return (card.querySelector('.discover-card__name, h5, .card-title') || card).innerText.trim().split('\\n')[0]; });")[0];
        });

        return $names;
    }
}
