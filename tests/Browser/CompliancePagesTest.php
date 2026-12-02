<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A jogi megfelelőségi oldalak (checkpoint, dokumentumok, impresszum).
 */
class CompliancePagesTest extends DuskTestCase
{
    public function test_a_user_with_missing_acceptances_must_accept_the_documents_at_the_checkpoint(): void
    {
        $user = $this->createCompliantUser(['accepted_compliance' => []]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $browser->waitForLocation('/compliance/checkpoint')
                ->check('terms')
                ->press(trans('legal-compliance.accept_policies'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);
        });

        $this->assertNotEmpty($user->fresh()->accepted_compliance);
    }

    public function test_the_checkpoint_redirects_away_when_nothing_is_pending(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/compliance/checkpoint')
                ->assertPathIs('/home');
        });
    }

    public function test_the_imprint_page_shows_for_a_guest(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/impresszum');
            $this->acceptCookies($browser);

            $browser->assertSee(__('impressum.page_title'))
                ->assertGuest();
        });
    }

    public function test_the_public_legal_documents_are_readable_for_a_guest(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/compliance');
            $this->acceptCookies($browser);

            $browser->assertPathIs('/compliance')
                ->assertSee(trans('legal-compliance.headings.checkpoint'));
        });
    }
}
