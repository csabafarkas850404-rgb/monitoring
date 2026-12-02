<?php

namespace Tests\Browser;

use App\Models\FaqCategory;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Segítségkérés (vendégként és belépve).
 */
class SupportJourneyTest extends DuskTestCase
{
    public function test_a_guest_sends_a_support_ticket_with_an_email_address(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->logout()->visit('/support/report');
            $this->acceptCookies($browser);

            $browser->waitFor('#support-category')
                ->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)');

            // Email nélkül nem megy el: a szerver hibát jelez, és az űrlap újra kezdődik.
            $browser->type('body', 'Nem tudok belépni.')
                ->press(__('support.report.ticket_submit'))
                ->waitForText($this->requiredFieldMessage('guest_email'));
            $this->assertSame(0, SupportTicket::count());

            $browser->waitFor('#support-category')
                ->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)')
                ->type('guest_email', 'vendeg@example.com')
                ->type('subject', 'Belépési gond')
                ->type('body', 'Nem tudok belépni.')
                ->press(__('support.report.ticket_submit'))
                ->waitForText(__('support.report.submitted'));
        });

        $ticket = SupportTicket::firstOrFail();
        $this->assertSame('vendeg@example.com', $ticket->guest_email);
        $this->assertNull($ticket->user_id);
    }

    public function test_a_user_goes_from_a_faq_category_to_a_ticket_and_finds_it_in_the_list(): void
    {
        // A DatabaseSeeder a GYIK-tartalmat is feltölti: egy valódi kategória és kérdése.
        $category = FaqCategory::where('is_active', true)->whereHas('items', fn ($query) => $query->where('is_active', true))->orderBy('sort_order')->firstOrFail();
        $item = $category->items()->where('is_active', true)->orderBy('sort_order')->firstOrFail();
        $categoryTitle = $category->translated('title');
        $question = $item->translated('question');
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user, $category, $categoryTitle, $question) {
            $browser->loginAs($user)->visit('/support/report');
            $this->acceptCookies($browser);

            $browser->waitFor('#support-category')
                ->select('#support-category', $category->key)
                ->waitForText($question);

            // A GYIK nem segített: a gomb a ticket-űrlapra visz (AI nélkül egyenesen).
            $browser->click('#support-try-chat-btn')
                ->waitFor('#support-ticket-form-card:not(.d-none)')
                ->assertMissing('#support-ticket-email')
                ->type('subject', 'Dupla terhelés')
                ->type('body', 'Kétszer vontak le pénzt.')
                ->press(__('support.report.ticket_submit'))
                ->waitForText(__('support.report.submitted'));

            $browser->visit('/support/my-tickets')
                ->waitForText($categoryTitle)
                ->clickLink(__('support.my_tickets.view_link'))
                ->waitForText('Kétszer vontak le pénzt.');

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertSame($user->id, SupportTicket::firstOrFail()->user_id);
    }

    public function test_a_ticket_without_a_message_or_with_a_huge_one_is_rejected(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/support/report');
            $this->acceptCookies($browser);

            $browser->waitFor('#support-category')
                ->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)');

            $browser->script("document.getElementById('support-ticket-message').removeAttribute('required');");
            $browser->press(__('support.report.ticket_submit'))
                ->waitUsing(5, 250, fn () => str_contains($browser->text(''), $this->requiredFieldMessage('body')) || $browser->element('.alert-danger') !== null, 'Üres üzenetre nem jelent meg hiba.');

            $browser->visit('/support/report')->waitFor('#support-category')
                ->select('#support-category', '__other__')
                ->waitFor('#support-ticket-form-card:not(.d-none)');
            $browser->script("document.getElementById('support-ticket-message').value = 'x'.repeat(4001);");
            $browser->press(__('support.report.ticket_submit'))
                ->waitUsing(5, 250, fn () => $browser->element('.alert-danger') !== null, 'A túl hosszú üzenetre nem jelent meg hiba.');
        });

        $this->assertSame(0, SupportTicket::count());
    }

}
