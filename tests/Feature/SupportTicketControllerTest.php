<?php

namespace Tests\Feature;

use App\Enums\SupportTicketAuthorType;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Saját hibabejelentéseim" - a user csak a saját ticketjeit és az azokra
 * adott admin válaszokat láthatja.
 */
class SupportTicketControllerTest extends TestCase
{
    use RefreshDatabase;

    private function ticketOf(?User $user, string $body = 'Nem tudok belépni.'): SupportTicket
    {
        return SupportTicket::create([
            'user_id' => $user?->id,
            'guest_email' => $user === null ? 'vendeg@example.com' : null,
            'original_locale' => 'hu',
            'original_body' => $body,
        ]);
    }

    private function showLink(SupportTicket $ticket): string
    {
        return 'href="'.route('support.tickets.show', $ticket->id).'"';
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/support/my-tickets')->assertRedirect(route('login'));
    }

    public function test_the_list_shows_only_the_users_own_tickets(): void
    {
        $user = User::factory()->create();
        $ownTicket = $this->ticketOf($user);
        $otherUsersTicket = $this->ticketOf(User::factory()->create());

        $response = $this->actingAs($user)->get('/support/my-tickets');

        $response->assertSee($this->showLink($ownTicket), false);
        $response->assertDontSee($this->showLink($otherUsersTicket), false);
    }

    public function test_the_list_shows_an_empty_state_without_tickets(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/support/my-tickets');

        $response->assertSee(__('support.my_tickets.empty'));
    }

    public function test_a_ticket_shows_the_users_message_and_the_admin_replies(): void
    {
        $user = User::factory()->create();
        $ticket = $this->ticketOf($user, 'Nem jön meg a megerősítő email.');
        SupportTicketReply::create([
            'support_ticket_id' => $ticket->id,
            'author_type' => SupportTicketAuthorType::Admin,
            'body' => 'Nézd meg a spam mappát is.',
        ]);

        $response = $this->actingAs($user)->get(route('support.tickets.show', $ticket->id));

        $response->assertSeeInOrder(['Nem jön meg a megerősítő email.', __('support.my_tickets.admin_reply_label'), 'Nézd meg a spam mappát is.']);
    }

    /**
     * 404 és nem 403: egy idegen ticket létezése se derüljön ki.
     */
    public function test_another_users_ticket_is_not_found(): void
    {
        $user = User::factory()->create();
        $otherUsersTicket = $this->ticketOf(User::factory()->create(), 'Másik user titkos üzenete.');

        $response = $this->actingAs($user)->get(route('support.tickets.show', $otherUsersTicket->id));

        $response->assertNotFound();
        $response->assertDontSee('Másik user titkos üzenete.');
    }

    public function test_a_guest_submitted_ticket_is_not_visible_to_a_logged_in_user_with_another_email(): void
    {
        $user = User::factory()->create(['email' => 'masik@example.com']);
        $guestTicket = $this->ticketOf(null);

        $this->actingAs($user)->get(route('support.tickets.show', $guestTicket->id))->assertNotFound();
    }

    public function test_guest_tickets_from_the_verified_email_address_are_listed_and_openable(): void
    {
        $user = User::factory()->create(['email' => 'Vendeg@Example.com']);
        $guestTicket = $this->ticketOf(null);

        $this->actingAs($user)->get('/support/my-tickets')->assertSee($this->showLink($guestTicket), false);
        $this->actingAs($user)->get(route('support.tickets.show', $guestTicket->id))->assertOk();
    }

    public function test_a_guest_address_typed_with_capitals_is_stored_lowercase_and_still_matches_the_user(): void
    {
        $user = User::factory()->create(['email' => 'vendeg@example.com']);
        $guestTicket = SupportTicket::create([
            'guest_email' => ' Vendeg@Example.COM ',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $this->assertSame('vendeg@example.com', $guestTicket->fresh()->guest_email);
        $this->actingAs($user)->get('/support/my-tickets')->assertSee($this->showLink($guestTicket), false);
    }

    public function test_guest_tickets_are_hidden_when_the_email_address_is_not_verified(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'vendeg@example.com']);
        $guestTicket = $this->ticketOf(null);

        $this->actingAs($user)->get('/support/my-tickets')->assertDontSee($this->showLink($guestTicket), false);
        $this->actingAs($user)->get(route('support.tickets.show', $guestTicket->id))->assertNotFound();
    }

    public function test_a_guest_ticket_from_another_address_stays_hidden(): void
    {
        $user = User::factory()->create(['email' => 'masik@example.com']);
        $guestTicket = $this->ticketOf(null);

        $this->actingAs($user)->get('/support/my-tickets')->assertDontSee($this->showLink($guestTicket), false);
    }
}
