<?php

namespace Tests\Browser;

use App\Models\DynamoUserMatch;
use App\Models\FaqCategory;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\MatchesService;
use App\Services\QrService;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Segítségkérés (vendégként és belépve) és a QR-meghívó útja egy még nem
 * regisztrált embertől a matchig.
 */
class SupportAndInviteJourneyTest extends DuskTestCase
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

    public function test_a_guest_opening_an_invitation_registers_and_is_connected_to_the_inviter(): void
    {
        $inviter = $this->createCompliantUser(['name' => 'Meghívó Mónika']);
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $this->browse(function (Browser $browser) use ($token) {
            $browser->logout()->visit("/qr/accept/{$token}");
            $this->acceptCookies($browser);
            $browser->waitForLocation('/login')->waitForText(__('qr.login_required'));

            // A regisztráció, az email-igazítás és az onboarding után a főoldal a meghívóra visz.
            $browser->visit('/register?country_code=HU')
                ->type('email', 'marki@example.com')
                ->type('password', 'Teszt-Jelszo123!')
                ->type('password_confirmation', 'Teszt-Jelszo123!')
                ->check('terms')
                ->press(__('auth.Register'))
                ->waitForLocation('/email/verify');

            $user = User::where('email', 'marki@example.com')->firstOrFail();
            $browser->visit(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]));

            // Az email-igazítás után az onboarding jön, annak végén a főoldal
            // (a sessionben tartott kóddal) a meghívóra visz.
            $this->completeOnboarding($browser, 'Meghívott Márk');
            $browser->waitForLocation("/qr/accept/{$token}")
                ->assertSee(__('qr.accept_question', ['name' => 'Meghívó Mónika']))
                ->press(__('qr.accept_button'))
                ->waitForLocation('/matches')
                ->waitFor('.match-card')
                ->assertSeeIn('.match-card', 'Meghívó Mónika');
        });

        $newUser = User::where('email', 'marki@example.com')->firstOrFail();
        $this->assertTrue(app(MatchesService::class)->getMatchedUserIds($inviter->id)->contains($newUser->id));
    }

    public function test_an_invitation_code_can_only_be_used_once(): void
    {
        $inviter = $this->createCompliantUser(['name' => 'Meghívó Mátyás']);
        $first = $this->createCompliantUser();
        $second = $this->createCompliantUser();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $this->browse(function (Browser $browser) use ($first, $token) {
            $browser->loginAs($first)->visit("/qr/accept/{$token}");
            $this->acceptCookies($browser);
            $browser->press(__('qr.accept_button'))->waitForLocation('/matches');
        });

        $this->browse(function (Browser $browser) use ($second, $token) {
            $browser->loginAs($second)->visit("/qr/accept/{$token}");
            $this->acceptCookies($browser);

            // A kód egyszer használatos: a második user már érvénytelen kódot lát.
            // Lassú (CI) kiszolgálón az átirányítás és a flash üzenet több mint 5 mp.
            $browser->waitForLocation('/home', 15)
                ->waitForText(__('qr.errors.invalid_code'), 15);
        });

        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $inviter->id, 'matched_user_id' => $first->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $inviter->id, 'matched_user_id' => $second->id]));
    }
}
