<?php

namespace Tests\Browser;

use App\Models\DynamoUserMatch;
use App\Services\MatchesService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A "Matches" oldal (resources/js/matches.js): a kártyákat a JS rajzolja ki
 * a /matches/list válaszából, az "Új" jelölést a /matches/mark-seen adja.
 */
class MatchesTest extends DuskTestCase
{
    public function test_a_new_match_is_shown_with_the_new_badge_only_on_the_first_visit(): void
    {
        $user = $this->createCompliantUser();
        $matchedUser = $this->createCompliantUser(['name' => 'Matchelt Márta']);
        app(MatchesService::class)->createMatch($matchedUser->id, $user->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/matches');
            $this->acceptCookies($browser);

            $browser->waitFor('.match-card')
                ->assertSeeIn('.match-card', 'Matchelt Márta')
                ->assertSeeIn('.match-card .match-card__badge', __('matches.new_badge'));

            $browser->visit('/matches')
                ->waitFor('.match-card')
                ->assertMissing('.match-card__badge');

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }

    public function test_unmatching_from_the_card_menu_removes_the_card_and_the_match(): void
    {
        $user = $this->createCompliantUser();
        $matchedUser = $this->createCompliantUser(['name' => 'Leválasztott Lili']);
        app(MatchesService::class)->createMatch($user->id, $matchedUser->id);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/matches');
            $this->acceptCookies($browser);

            $browser->waitFor('.match-card')
                ->click('.match-card__menu-btn')
                ->waitFor('.match-card [data-action="unmatch"]')
                ->click('.match-card [data-action="unmatch"]')
                ->waitFor('#matches-confirm-modal.show')
                ->assertSeeIn('#matches-confirm-body', 'Leválasztott Lili')
                ->click('#matches-confirm-submit-btn')
                ->waitForText(__('matches.empty_state'))
                ->assertMissing('.match-card');
        });

        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $matchedUser->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $matchedUser->id, 'matched_user_id' => $user->id]));
    }
}
