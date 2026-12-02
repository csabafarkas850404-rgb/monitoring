<?php

namespace Tests\Feature;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketReplyNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminSupportTicketControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_superadmin_cannot_access_the_ticket_admin_screen(): void
    {
        $userAdmin = User::factory()->useradmin()->create();

        $response = $this->actingAs($userAdmin)->get('/admin/support-tickets');

        $response->assertForbidden();
    }

    public function test_superadmin_sees_the_ticket_in_the_list(): void
    {
        $admin = User::factory()->admin()->create();
        SupportTicket::create([
            'guest_email' => 'vendeg@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $response = $this->actingAs($admin)->get('/admin/support-tickets');

        $response->assertOk();
        $response->assertSee('vendeg@example.com');
    }

    public function test_replying_notifies_the_guest_by_email_and_marks_the_ticket_answered(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'vendeg@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.support-tickets.reply', $ticket->id), [
            'body' => 'Próbáld meg a jelszó-visszaállítást.',
        ]);

        $response->assertRedirect(route('admin.support-tickets.show', $ticket->id));
        $this->assertDatabaseHas('support_ticket_replies', [
            'support_ticket_id' => $ticket->id,
            'body' => 'Próbáld meg a jelszó-visszaállítást.',
        ]);
        $ticket->refresh();
        $this->assertSame(SupportTicketStatus::Answered, $ticket->status);
        Notification::assertSentOnDemand(
            SupportTicketReplyNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'vendeg@example.com',
        );
    }

    public function test_replying_with_close_closes_the_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'vendeg@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $this->actingAs($admin)->post(route('admin.support-tickets.reply', $ticket->id), [
            'body' => 'Rendben, lezárom.',
            'close' => '1',
        ]);

        $ticket->refresh();
        $this->assertSame(SupportTicketStatus::Closed, $ticket->status);
        $this->assertNotNull($ticket->closed_at);
    }

    public function test_close_without_reply_closes_the_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'vendeg@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $this->actingAs($admin)->post(route('admin.support-tickets.close', $ticket->id));

        $ticket->refresh();
        $this->assertSame(SupportTicketStatus::Closed, $ticket->status);
    }

    public function test_translate_sets_the_translated_body_and_flashes_success(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => 'Nem tudok belépni a fiókomba.'],
                ],
            ], 200),
        ]);

        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'guest@example.com',
            'original_locale' => 'en',
            'original_body' => 'I cannot log into my account.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.support-tickets.translate', $ticket->id));

        $response->assertRedirect(route('admin.support-tickets.show', $ticket->id));
        $response->assertSessionHas('success');
        $this->assertSame('Nem tudok belépni a fiókomba.', $ticket->fresh()->translated_body);

        Http::assertSent(fn (HttpRequest $request) => $request['messages'][0]['content'] === 'I cannot log into my account.');
    }

    public function test_translate_flashes_an_error_without_ai_configured(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'guest@example.com',
            'original_locale' => 'en',
            'original_body' => 'I cannot log into my account.',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.support-tickets.translate', $ticket->id));

        $response->assertRedirect(route('admin.support-tickets.show', $ticket->id));
        $response->assertSessionHas('error');
        $this->assertNull($ticket->fresh()->translated_body);
    }

    public function test_show_renders_a_translate_button_for_a_non_hungarian_ticket_without_translation(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'guest@example.com',
            'original_locale' => 'en',
            'original_body' => 'I cannot log into my account.',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.support-tickets.show', $ticket->id));

        $response->assertOk();
        // A gomb űrlapjának címére ellenőrzünk (nem a felirat szövegére): a
        // oldal tetején lévő Útmutató kártya a felirat szövegét is idézi.
        $response->assertSee('action="'.route('admin.support-tickets.translate', $ticket->id).'"', false);
    }

    public function test_show_does_not_render_a_translate_button_for_a_hungarian_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::create([
            'guest_email' => 'guest@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.support-tickets.show', $ticket->id));

        $response->assertOk();
        $response->assertDontSee('action="'.route('admin.support-tickets.translate', $ticket->id).'"', false);
    }
}
