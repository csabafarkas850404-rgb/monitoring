<?php

namespace Tests\Feature;

use App\Enums\SupportTicketStatus;
use App\Jobs\TranslateSupportTicketJob;
use App\Models\FaqCategory;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupportReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeCategories(): void
    {
        FaqCategory::create([
            'key' => 'registration',
            'title' => ['hu' => 'Regisztráció', 'en' => 'Registration'],
            'guest_reportable' => true,
        ]);
        FaqCategory::create([
            'key' => 'chat',
            'title' => ['hu' => 'Üzenetek', 'en' => 'Chat'],
            'guest_reportable' => false,
        ]);
    }

    public function test_guest_only_sees_guest_reportable_categories_on_the_report_page(): void
    {
        $this->makeCategories();

        $response = $this->withHeaders(['Accept-Language' => 'hu'])->get('/support/report');

        $response->assertOk();
        $response->assertSee('&quot;key&quot;:&quot;registration&quot;', false);
        $response->assertDontSee('&quot;key&quot;:&quot;chat&quot;', false);
    }

    public function test_logged_in_user_sees_every_category_on_the_report_page(): void
    {
        $this->makeCategories();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->withHeaders(['Accept-Language' => 'hu'])->get('/support/report');

        $response->assertOk();
        $response->assertSee('&quot;key&quot;:&quot;registration&quot;', false);
        $response->assertSee('&quot;key&quot;:&quot;chat&quot;', false);
    }

    /**
     * A resources/js/support.js AI-chatbot lépése (escalate()) korábban
     * MINDIG megjelent bejelentkezett usernek, akkor is, ha nincs
     * ANTHROPIC_API_KEY beállítva - az user csak az első üzenetküldés után,
     * egy null válasszal szembesült, mire a JS csendben átugrott a ticket-
     * formra. A data-ai-enabled flag (App\Services\SupportChatbotService::
     * isConfigured()) ezt előre jelzi a kliensnek, hogy a chat-lépés eleve
     * fel se ajánlódjon, ha úgysem működne.
     */
    public function test_the_page_reports_ai_as_disabled_when_no_anthropic_key_is_configured(): void
    {
        config(['services.anthropic.api_key' => null]);
        $this->makeCategories();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/support/report');

        $response->assertOk();
        $response->assertSee('data-ai-enabled="0"', false);
    }

    public function test_the_page_reports_ai_as_enabled_when_an_anthropic_key_is_configured(): void
    {
        config(['services.anthropic.api_key' => 'test-key']);
        $this->makeCategories();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/support/report');

        $response->assertOk();
        $response->assertSee('data-ai-enabled="1"', false);
    }

    public function test_guest_cannot_submit_a_ticket_for_a_non_guest_reportable_category(): void
    {
        $this->makeCategories();

        $response = $this->post('/support/report', [
            'category_key' => 'chat',
            'body' => 'Nem működik az üzenetküldés.',
            'guest_email' => 'vendeg@example.com',
        ]);

        $response->assertSessionHasErrors('category_key');
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_guest_can_submit_the_other_category_directly_with_an_email(): void
    {
        $this->makeCategories();

        $response = $this->post('/support/report', [
            'body' => 'Valami mással kapcsolatos problémám van.',
            'guest_email' => 'vendeg@example.com',
        ]);

        $response->assertRedirect(route('support.report.index'));
        $this->assertDatabaseHas('support_tickets', [
            'guest_email' => 'vendeg@example.com',
            'faq_category_id' => null,
            'status' => SupportTicketStatus::Open->value,
        ]);
    }

    public function test_logged_in_user_can_submit_a_ticket_for_an_allowed_category(): void
    {
        $this->makeCategories();
        $user = User::factory()->create();
        $category = FaqCategory::where('key', 'chat')->first();

        $response = $this->actingAs($user)->post('/support/report', [
            'category_key' => 'chat',
            'body' => 'Nem tudok üzenetet küldeni.',
        ]);

        $response->assertRedirect(route('support.report.index'));
        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $user->id,
            'faq_category_id' => $category->id,
            'original_body' => 'Nem tudok üzenetet küldeni.',
        ]);
    }

    /**
     * A fordítás SZÁNDÉKOSAN NEM itt indul automatikusan - lásd
     * App\Jobs\TranslateSupportTicketJob docblockja: az admin gombnyomásra
     * indítja a ticket show oldalán (App\Http\Controllers\Admin\
     * AdminSupportTicketController::translate()), lásd
     * AdminSupportTicketControllerTest.
     */
    public function test_non_hungarian_submission_does_not_dispatch_the_translation_job(): void
    {
        Bus::fake();
        $this->makeCategories();
        $user = User::factory()->create();

        $this->actingAs($user)->withHeaders(['Accept-Language' => 'en'])->post('/support/report', [
            'category_key' => 'chat',
            'body' => 'I cannot send a message.',
        ]);

        $ticket = SupportTicket::first();
        $this->assertNotNull($ticket);
        $this->assertSame('en', $ticket->original_locale);
        Bus::assertNotDispatched(TranslateSupportTicketJob::class);
    }

    public function test_hungarian_submission_does_not_dispatch_the_translation_job(): void
    {
        Bus::fake();
        $this->makeCategories();
        $user = User::factory()->create();

        $this->actingAs($user)->withHeaders(['Accept-Language' => 'hu'])->post('/support/report', [
            'category_key' => 'chat',
            'body' => 'Nem tudok üzenetet küldeni.',
        ]);

        Bus::assertNotDispatched(TranslateSupportTicketJob::class);
    }

    public function test_chat_transcript_sent_as_a_json_string_is_stored_as_an_array(): void
    {
        $this->makeCategories();
        $user = User::factory()->create();

        $transcript = json_encode([
            ['role' => 'user', 'content' => 'Nem tudok üzenetet küldeni.'],
            ['role' => 'assistant', 'content' => 'Próbáltad újratölteni az oldalt?'],
        ]);

        $response = $this->actingAs($user)->post('/support/report', [
            'category_key' => 'chat',
            'body' => 'Újratöltés után sem működik.',
            'chat_transcript' => $transcript,
        ]);

        $response->assertRedirect(route('support.report.index'));
        $ticket = SupportTicket::first();
        $this->assertCount(2, $ticket->chat_transcript);
        $this->assertSame('Nem tudok üzenetet küldeni.', $ticket->chat_transcript[0]['content']);
    }

    public function test_guest_without_a_turnstile_token_is_rejected_when_turnstile_is_configured(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $response = $this->post('/support/report', [
            'body' => 'Nem tudok belépni.',
            'guest_email' => 'vendeg@example.com',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_guest_with_a_valid_turnstile_token_can_submit(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->post('/support/report', [
            'body' => 'Nem tudok belépni.',
            'guest_email' => 'vendeg@example.com',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect(route('support.report.index'));

        $this->assertDatabaseCount('support_tickets', 1);
    }

    public function test_guest_with_an_invalid_turnstile_token_is_rejected(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->post('/support/report', [
            'body' => 'Nem tudok belépni.',
            'guest_email' => 'vendeg@example.com',
            'cf-turnstile-response' => 'bad-token',
        ])->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_logged_in_user_does_not_need_a_turnstile_token(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/support/report', ['body' => 'Nem működik.'])
            ->assertRedirect(route('support.report.index'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('support_tickets', 1);
    }

    public function test_guest_cannot_attach_a_chat_transcript(): void
    {
        $response = $this->post('/support/report', [
            'body' => 'Nem tudok belépni.',
            'guest_email' => 'vendeg@example.com',
            'chat_transcript' => json_encode([['role' => 'user', 'content' => 'Segítség']]),
        ]);

        $response->assertSessionHasErrors('chat_transcript');
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_the_report_route_blocks_known_bot_user_agents(): void
    {
        $this->withHeader('User-Agent', 'curl/8.0')->post('/support/report', [
            'body' => 'Spam',
            'guest_email' => 'bot@example.com',
        ])->assertForbidden();
    }

    public function test_transcript_with_too_many_messages_is_rejected(): void
    {
        $user = User::factory()->create();
        $turns = array_fill(0, config('support.ticket.transcript_max_messages') + 1, ['role' => 'user', 'content' => 'x']);

        $this->actingAs($user)->post('/support/report', ['body' => 'Hiba', 'chat_transcript' => json_encode($turns)])
            ->assertSessionHasErrors('chat_transcript');
    }

    public function test_transcript_with_an_oversized_message_is_rejected(): void
    {
        $user = User::factory()->create();
        $turns = [['role' => 'user', 'content' => str_repeat('a', config('support.ticket.transcript_max_message_length') + 1)]];

        $this->actingAs($user)->post('/support/report', ['body' => 'Hiba', 'chat_transcript' => json_encode($turns)])
            ->assertSessionHasErrors('chat_transcript.0.content');
    }

    public function test_transcript_exceeding_the_total_length_is_rejected(): void
    {
        config(['support.ticket.transcript_max_total_length' => 100]);
        $user = User::factory()->create();
        $turns = [
            ['role' => 'user', 'content' => str_repeat('a', 60)],
            ['role' => 'assistant', 'content' => str_repeat('b', 60)],
        ];

        $this->actingAs($user)->post('/support/report', ['body' => 'Hiba', 'chat_transcript' => json_encode($turns)])
            ->assertSessionHasErrors('chat_transcript');
    }
}
