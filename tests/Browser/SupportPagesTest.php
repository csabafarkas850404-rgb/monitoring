<?php

namespace Tests\Browser;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\UserReportAppeal;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A támogatás oldalai (saját ticketek) és a felfüggesztett fiók fellebbezése.
 * A hibabejelentő oldal betöltése a MainPagesTest-ben van.
 */
class SupportPagesTest extends DuskTestCase
{
    public function test_a_user_sees_their_ticket_with_the_admin_reply(): void
    {
        $user = $this->createCompliantUser();
        $ticket = $this->createTicket($user, 'Nem megy a fizetés');
        SupportTicketReply::create(['support_ticket_id' => $ticket->id, 'author_type' => 'admin', 'author_id' => null, 'body' => 'Megnéztük, javítottuk.']);
        $ticket->update(['status' => SupportTicketStatus::Answered]);

        $this->browse(function (Browser $browser) use ($user, $ticket) {
            $browser->loginAs($user)->visit('/support/my-tickets');
            $this->acceptCookies($browser);

            // waitForText: a Turbo-navigáció után az oldal tartalma a helyváltozás után érkezik.
            $browser->waitForText(SupportTicketStatus::Answered->label())
                ->clickLink(__('support.my_tickets.view_link'))
                ->waitForLocation("/support/my-tickets/{$ticket->id}")
                ->assertSourceHas('Nem megy a fizetés')
                ->waitForText('A fizetésem nem megy át, kérem segítsenek.')
                ->waitForText('Megnéztük, javítottuk.')
                ->clickLink(__('support.my_tickets.back_to_list'))
                ->waitForLocation('/support/my-tickets');
        });
    }

    public function test_the_ticket_list_is_empty_for_a_new_user(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/support/my-tickets');
            $this->acceptCookies($browser);

            $browser->waitForText(__('support.my_tickets.empty'));
        });
    }

    public function test_another_users_ticket_is_not_found(): void
    {
        $owner = $this->createCompliantUser();
        $ticket = $this->createTicket($owner, 'Titkos ticket');
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user, $ticket) {
            $browser->loginAs($user)->visit("/support/my-tickets/{$ticket->id}")
                ->assertSee('404')
                ->assertDontSee('Titkos ticket');
        });
    }

    public function test_a_suspended_user_can_submit_an_appeal(): void
    {
        $user = $this->createCompliantUser(['suspended_at' => now(), 'suspension_reason' => 'Szabálysértő viselkedés']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/appeal');
            $this->acceptCookies($browser);

            // A waitFor* hívások elavult elemnél (az oldal cseréje közben) újrapróbálnak, az
            // assertSee() viszont egyszer olvas, és StaleElementReferenceException-nel elbukhat.
            $browser->waitForText('Szabálysértő viselkedés')
                ->waitFor('textarea[name="message"]')
                ->type('message', 'Tévedés történt, kérem vizsgálják felül.')
                ->press(__('appeal.submit'))
                ->waitForText(__('appeal.submitted'))
                ->waitForText(__('appeal.pending_title'))
                ->waitUntilMissing('textarea[name="message"]');
        });

        $this->assertDatabaseHas('user_report_appeals', ['user_id' => $user->id, 'message' => 'Tévedés történt, kérem vizsgálják felül.']);
    }

    public function test_a_suspended_user_is_sent_to_the_appeal_page_from_other_pages(): void
    {
        $user = $this->createCompliantUser(['suspended_at' => now(), 'suspension_reason' => 'Teszt']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/discover')
                ->assertPathIs('/appeal');
        });
    }

    public function test_an_unsuspended_user_cannot_appeal(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/appeal');
            $this->acceptCookies($browser);

            // A form látszik ugyan, de a beküldés 403 (lásd AppealController::store).
            $browser->type('message', 'Nem vagyok felfüggesztve.')
                ->press(__('appeal.submit'))
                ->assertDontSee(__('appeal.submitted'));
        });

        $this->assertSame(0, UserReportAppeal::count());
    }

    private function createTicket(User $user, string $subject): SupportTicket
    {
        return SupportTicket::create([
            'user_id' => $user->id,
            'subject' => $subject,
            'original_locale' => 'hu',
            'original_body' => 'A fizetésem nem megy át, kérem segítsenek.',
            'status' => SupportTicketStatus::Open,
        ]);
    }
}
