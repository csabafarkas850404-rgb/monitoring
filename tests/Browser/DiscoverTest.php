<?php

namespace Tests\Browser;

use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Services\UserLocationService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A Discover oldal (resources/js/discover.js): a közeli felhasználók
 * kártyáit a JS rajzolja ki, egy kártyára kattintva lájk megy le (a match
 * csak viszonzott lájknál jön létre, lásd MatchesService::likeUser()).
 */
class DiscoverTest extends DuskTestCase
{
    public function test_clicking_a_nearby_user_sends_a_like_and_removes_the_card(): void
    {
        $user = $this->createCompliantUser();
        $nearbyUser = $this->createCompliantUser(['name' => 'Közeli Kata']);
        $locations = app(UserLocationService::class);
        $locations->recordLocation($user, 47.4979, 19.0402);
        $locations->recordLocation($nearbyUser, 47.5050, 19.0450);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/discover');
            $this->acceptCookies($browser);

            $browser->waitFor('.discover-card')
                ->assertSeeIn('.discover-card', 'Közeli Kata')
                ->click('.discover-card')
                ->waitForText(__('discover.liked_toast_title'))
                ->waitForText(__('discover.empty_state'))
                ->assertMissing('.discover-card');

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertTrue(DynamoUserLike::exists($user->id, $nearbyUser->id));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $nearbyUser->id]));
    }
}
