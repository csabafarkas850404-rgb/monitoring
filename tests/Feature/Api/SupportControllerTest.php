<?php

namespace Tests\Feature\Api;

use App\Enums\SupportTicketAuthorType;
use App\Enums\SupportTicketStatus;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\SupportChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/faq (nyilvános), GET|POST /support/tickets, GET
 * /support/tickets/{id} és POST /support/chat: a webes FaqController,
 * SupportReportController, SupportTicketController és SupportChatController
 * megfelelői.
 */
class SupportControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function category(string $key = 'discover', bool $guestReportable = false): FaqCategory
    {
        return FaqCategory::create([
            'key' => $key,
            'title' => ['hu' => 'Felfedezés', 'en' => 'Discover'],
            'guest_reportable' => $guestReportable,
            'sort_order' => 1,
        ]);
    }

    private function ticketOf(?User $user, string $body = 'Nem tudok belépni.', ?string $guestEmail = null): SupportTicket
    {
        return SupportTicket::create([
            'user_id' => $user?->id,
            'guest_email' => $user === null ? ($guestEmail ?? 'vendeg@example.com') : null,
            'original_locale' => 'hu',
            'original_body' => $body,
        ]);
    }

    // ---------- GYIK ----------

    public function test_the_faq_is_public_and_localized_by_the_accept_language_header(): void
    {
        $category = $this->category();
        FaqItem::create([
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Hogyan matchelek valakivel?', 'en' => 'How do I match?'],
            'answer' => ['hu' => 'Kattints a szívecskére.', 'en' => 'Tap the heart icon.'],
        ]);

        $hungarian = $this->getJson('/api/v1/faq', ['Accept-Language' => 'hu'])
            ->assertOk()
            ->assertJsonPath('data.0.key', 'discover')
            ->assertJsonPath('data.0.title', 'Felfedezés')
            ->assertJsonPath('data.0.items.0.question', 'Hogyan matchelek valakivel?');

        $this->assertStringContainsString('public', $hungarian->headers->get('Cache-Control'));
        $this->assertSame('Accept-Language', $hungarian->headers->get('Vary'));

        $this->getJson('/api/v1/faq', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Discover')
            ->assertJsonPath('data.0.items.0.answer', 'Tap the heart icon.');
    }

    // ---------- jegyek ----------

    public function test_the_ticket_endpoints_require_a_token(): void
    {
        $this->getJson('/api/v1/support/tickets')->assertUnauthorized();
        $this->postJson('/api/v1/support/tickets', ['body' => 'Segítség'])->assertUnauthorized();
        $this->getJson('/api/v1/support/tickets/1')->assertUnauthorized();
        $this->postJson('/api/v1/support/chat', ['message' => 'Segítség'])->assertUnauthorized();
    }

    public function test_an_oversized_chat_transcript_is_rejected_on_the_api(): void
    {
        $user = User::factory()->create();
        $turns = array_fill(0, config('support.ticket.transcript_max_messages') + 1, ['role' => 'user', 'content' => 'x']);

        $this->postJson('/api/v1/support/tickets', ['body' => 'Hiba', 'chat_transcript' => $turns], $this->bearer($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('chat_transcript');
    }

    public function test_the_api_ticket_does_not_need_a_turnstile_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        $user = User::factory()->create();

        $this->postJson('/api/v1/support/tickets', ['body' => 'Hiba'], $this->bearer($user))->assertCreated();
    }

    public function test_a_ticket_is_submitted_in_the_language_of_the_request(): void
    {
        $this->category();
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/support/tickets', [
            'category_key' => 'discover',
            'subject' => 'Nem látom a találatokat',
            'body' => 'A Felfedezés üres.',
            'chat_transcript' => [['role' => 'user', 'content' => 'Segítség!'], ['role' => 'assistant', 'content' => 'Mi a gond?']],
        ], [...$this->bearer($user), 'Accept-Language' => 'de'])
            ->assertCreated()
            ->assertJsonPath('data.subject', 'Nem látom a találatokat')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.category.key', 'discover');

        $ticket = SupportTicket::findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $ticket->user_id);
        $this->assertNull($ticket->guest_email);
        $this->assertSame('de', $ticket->original_locale);
        $this->assertSame('A Felfedezés üres.', $ticket->original_body);
        $this->assertCount(2, $ticket->chat_transcript);
        $this->assertSame(SupportTicketStatus::Open, $ticket->status);
    }

    public function test_a_ticket_without_a_category_is_the_other_category(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/support/tickets', ['body' => 'Valami más.'], $this->bearer($user))
            ->assertCreated()
            ->assertJsonPath('data.category', null);
    }

    public function test_the_ticket_input_is_validated(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/support/tickets', ['body' => ''], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/v1/support/tickets', ['body' => str_repeat('a', 4001)], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/v1/support/tickets', ['body' => 'Szia', 'category_key' => 'nincs-ilyen'], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('category_key');
        $this->postJson('/api/v1/support/tickets', ['body' => 'Szia', 'chat_transcript' => [['role' => 'admin', 'content' => 'x']]], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('chat_transcript.0.role');
    }

    public function test_ticket_submission_is_throttled_to_five_per_hour(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/v1/support/tickets', ['body' => 'Szia'], $this->bearer($user))->assertCreated();
        }

        $this->postJson('/api/v1/support/tickets', ['body' => 'Szia'], $this->bearer($user))->assertTooManyRequests();
    }

    public function test_the_list_shows_only_the_visible_tickets_newest_first_with_a_cursor(): void
    {
        $user = User::factory()->create();
        $first = $this->ticketOf($user, 'Első');
        $second = $this->ticketOf($user, 'Második');
        $third = $this->ticketOf($user, 'Harmadik');
        $foreign = $this->ticketOf(User::factory()->create(), 'Idegen');
        $guestWithOwnEmail = $this->ticketOf(null, 'Vendégként', $user->email);

        $page = $this->getJson('/api/v1/support/tickets?limit=2', $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $guestWithOwnEmail->id)
            ->assertJsonPath('data.1.id', $third->id)
            ->assertJsonPath('meta.per_page', 2);
        $this->assertNotNull($page->json('meta.next_cursor'));
        // A listában nincs szöveg és válasz, csak az összefoglaló.
        $this->assertArrayNotHasKey('body', $page->json('data.0'));

        $this->getJson('/api/v1/support/tickets?limit=2&cursor='.urlencode($page->json('meta.next_cursor')), $this->bearer($user))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('meta.next_cursor', null);

        $this->assertNotContains($foreign->id, collect($this->getJson('/api/v1/support/tickets', $this->bearer($user))->json('data'))->pluck('id')->all());
    }

    public function test_a_guest_ticket_of_an_unverified_email_is_not_listed(): void
    {
        $user = User::factory()->unverified()->create();
        $this->ticketOf(null, 'Vendégként', $user->email);

        $this->getJson('/api/v1/support/tickets', $this->bearer($user))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_malformed_ticket_cursor_is_a_validation_error(): void
    {
        $this->getJson('/api/v1/support/tickets?cursor=nem-kurzor', $this->bearer(User::factory()->create()))
            ->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    public function test_a_ticket_shows_the_original_text_and_the_admin_replies(): void
    {
        $user = User::factory()->create();
        $ticket = $this->ticketOf($user);
        SupportTicketReply::create(['support_ticket_id' => $ticket->id, 'author_type' => SupportTicketAuthorType::Admin, 'author_id' => User::factory()->create()->id, 'body' => 'Írj a támogatásnak.']);

        $this->getJson("/api/v1/support/tickets/{$ticket->id}", $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.body', 'Nem tudok belépni.')
            ->assertJsonCount(1, 'data.replies')
            ->assertJsonPath('data.replies.0.body', 'Írj a támogatásnak.')
            ->assertJsonPath('data.replies.0.author', 'admin');
    }

    public function test_another_users_ticket_is_not_found(): void
    {
        $ticket = $this->ticketOf(User::factory()->create());

        $this->getJson("/api/v1/support/tickets/{$ticket->id}", $this->bearer(User::factory()->create()))->assertNotFound();
    }

    public function test_the_support_endpoints_work_with_an_unverified_email_and_an_incomplete_profile(): void
    {
        $user = User::factory()->unverified()->withoutProfile()->create();

        $this->getJson('/api/v1/support/tickets', $this->bearer($user))->assertOk();
        $this->postJson('/api/v1/support/tickets', ['body' => 'Nem tudom aktiválni.'], $this->bearer($user))->assertCreated();
    }

    // ---------- chatbot ----------

    public function test_the_chatbot_answers_with_the_reply_of_the_service(): void
    {
        $this->category();
        $user = User::factory()->create();
        $this->mock(SupportChatbotService::class)
            ->shouldReceive('respond')
            ->once()
            ->withArgs(fn (array $history, ?FaqCategory $category, string $message): bool => $category?->key === 'discover' && $message === 'Segítség!' && $history === [['role' => 'user', 'content' => 'Szia']])
            ->andReturn('Miben segíthetek?');

        $this->postJson('/api/v1/support/chat', [
            'category_key' => 'discover',
            'message' => 'Segítség!',
            'history' => [['role' => 'user', 'content' => 'Szia']],
        ], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.reply', 'Miben segíthetek?');
    }

    public function test_the_chatbot_reply_is_null_when_the_ai_is_unavailable(): void
    {
        $this->mock(SupportChatbotService::class)->shouldReceive('respond')->once()->andReturn(null);

        $this->postJson('/api/v1/support/chat', ['message' => 'Segítség!'], $this->bearer(User::factory()->create()))
            ->assertOk()
            ->assertJsonPath('data.reply', null);
    }

    public function test_the_chatbot_input_is_validated(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/support/chat', [], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->postJson('/api/v1/support/chat', ['message' => 'Szia', 'history' => [['role' => 'user', 'content' => str_repeat('a', 2001)]]], $this->bearer($user))
            ->assertUnprocessable()->assertJsonValidationErrors('history.0.content');
    }
}
