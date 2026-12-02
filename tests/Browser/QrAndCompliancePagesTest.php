<?php

namespace Tests\Browser;

use App\Services\QrService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A QR-meghívó (generálás, elfogadás) és a jogi megfelelőségi oldalak
 * (checkpoint, dokumentumok, impresszum).
 */
class QrAndCompliancePagesTest extends DuskTestCase
{
    public function test_a_user_can_generate_an_invitation_qr_code(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/qr/invite');
            $this->acceptCookies($browser);

            $browser->assertSee(__('qr.title'))
                ->assertPresent('svg, img')
                ->clickLink(__('qr.regenerate_button'))
                ->waitForLocation('/qr/invite/confirm');
        });
    }

    public function test_another_user_can_accept_an_invitation(): void
    {
        $inviter = $this->createCompliantUser(['name' => 'Meghívó Mária']);
        $guest = $this->createCompliantUser();
        $qrCode = app(QrService::class)->generateForUser($inviter)['token'];

        $this->browse(function (Browser $browser) use ($guest, $qrCode) {
            $browser->loginAs($guest)->visit("/qr/accept/{$qrCode}");
            $this->acceptCookies($browser);

            $browser->waitForText(__('qr.accept_question', ['name' => 'Meghívó Mária']))
                ->press(__('qr.accept_button'))
                ->waitForLocation('/matches')
                ->waitForText(__('qr.accept_success'));
        });
    }

    public function test_the_inviter_sees_their_own_code_instead_of_an_accept_button(): void
    {
        $inviter = $this->createCompliantUser();
        $qrCode = app(QrService::class)->generateForUser($inviter)['token'];

        $this->browse(function (Browser $browser) use ($inviter, $qrCode) {
            $browser->loginAs($inviter)->visit("/qr/accept/{$qrCode}");
            $this->acceptCookies($browser);

            $browser->waitForText(__('qr.accept_own_code'))
                ->assertMissing('form[action*="/qr/accept/"] button[type="submit"]');
        });
    }

    public function test_a_guest_opening_an_invitation_is_asked_to_log_in(): void
    {
        $inviter = $this->createCompliantUser();
        $qrCode = app(QrService::class)->generateForUser($inviter)['token'];

        $this->browse(function (Browser $browser) use ($qrCode) {
            $browser->visit("/qr/accept/{$qrCode}");
            $this->acceptCookies($browser);

            $browser->waitForLocation('/login')
                ->waitForText(__('qr.login_required'));
        });
    }

    public function test_an_unknown_invitation_code_returns_to_the_home_page(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/qr/accept/'.str_repeat('a', 32));
            $this->acceptCookies($browser);

            $browser->waitForLocation('/home')
                ->waitForText(__('qr.errors.invalid_code'));
        });
    }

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
