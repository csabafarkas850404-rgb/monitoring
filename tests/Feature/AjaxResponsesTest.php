<?php

namespace Tests\Feature;

use App\Models\DynamoUserMatch;
use App\Models\Profile;
use App\Models\User;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Az oldalak axios-hívásai (resources/js/matches.js, chat.js, report-form.js,
 * discover.js) JSON-t várnak. Egy átirányítást az axios követne, és a
 * hivatkozó oldal teljes HTML-jét letöltené "sikerként" - felesleges
 * kéréssel, és a kapu-middleware-eknél (felfüggesztés, jogi elfogadás, profil)
 * hamis sikerrel (pl. "Lájkoltad", pedig a lájk nem rögzült).
 */
class AjaxResponsesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    public function test_blocking_via_ajax_returns_json_instead_of_a_redirect(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $this->actingAs($user)->postJson("/users/{$target->id}/block")
            ->assertOk()
            ->assertJson(['message' => __('safety.blocked')]);

        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $user->id, 'blocked_id' => $target->id]);
    }

    public function test_blocking_yourself_via_ajax_returns_422_json(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson("/users/{$user->id}/block")
            ->assertUnprocessable()
            ->assertJson(['message' => __('safety.cannot_block_self')]);

        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_unblocking_via_ajax_returns_json_instead_of_a_redirect(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($user)->postJson("/users/{$target->id}/block")->assertOk();

        $this->deleteJson("/users/{$target->id}/block")
            ->assertOk()
            ->assertJson(['message' => __('safety.unblocked')]);

        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_reporting_via_ajax_returns_json_instead_of_a_redirect(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $target->id);

        $this->actingAs($user)->postJson("/users/{$target->id}/report", ['reason' => 'spam'])
            ->assertOk()
            ->assertJson(['message' => __('safety.reported')]);

        $this->assertDatabaseHas('user_reports', ['reporter_id' => $user->id, 'reported_user_id' => $target->id]);
    }

    public function test_reporting_yourself_via_ajax_returns_422_json(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson("/users/{$user->id}/report", ['reason' => 'spam'])
            ->assertUnprocessable()
            ->assertJson(['message' => __('safety.cannot_report_self')]);

        $this->assertDatabaseCount('user_reports', 0);
    }

    public function test_unmatching_via_ajax_returns_json_instead_of_a_redirect(): void
    {
        $user = User::factory()->create();
        $matchedUser = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $matchedUser->id);

        $this->actingAs($user)->postJson("/match/{$matchedUser->id}/unmatch")
            ->assertOk()
            ->assertJson(['message' => __('matches.unmatched')]);

        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $matchedUser->id]));
    }

    public function test_the_throttled_json_response_is_localized(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($user)->deleteJson('/location/manual')->assertRedirect();
        }

        $this->actingAs($user)->deleteJson('/location/manual')
            ->assertTooManyRequests()
            ->assertJson(['message' => __('errors.429.text')]);
    }

    public function test_a_suspended_user_gets_a_json_redirect_target_on_ajax_instead_of_html(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->getJson('/discover/list')
            ->assertForbidden()
            ->assertJson(['redirect' => route('appeal.show')]);
    }

    public function test_a_suspended_user_is_still_redirected_on_normal_page_requests(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->get('/discover')->assertRedirect(route('appeal.show'));
    }

    public function test_an_incomplete_profile_gets_a_json_redirect_target_on_ajax(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->postJson("/match/{$user->id}")
            ->assertForbidden()
            ->assertJson(['redirect' => route('onboarding.details')]);
    }

    public function test_an_incomplete_profile_is_still_redirected_on_normal_page_requests(): void
    {
        $user = User::factory()->withoutProfile()->create();
        Profile::query()->where('user_id', $user->id)->delete();

        $this->actingAs($user)->get('/discover')->assertRedirect(route('onboarding.details'));
    }

    public function test_payment_pages_ignore_array_shaped_record_ids(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/payment/status?payment_record_id[]=a')->assertNotFound();
        $this->actingAs($user)->get('/payment/success?payment_record_id[]=a')->assertOk();
        $this->actingAs($user)->get('/payment/cancel?payment_record_id[]=a')->assertRedirect(route('payment.choose'));
    }

    public function test_the_cookie_consent_can_be_saved_by_a_suspended_user(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->postJson(route('cookie-consent.store'))->assertOk();
    }

    public function test_an_oversized_numeric_id_is_a_404_instead_of_a_server_error(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/chat/99999999999999999999999/messages')->assertNotFound();
        $this->actingAs($user)->postJson('/chat/99999999999999999999999/read')->assertNotFound();
        $this->actingAs($user)->get('/support/my-tickets/99999999999999999999999')->assertNotFound();
    }

    public function test_an_array_shaped_password_is_rejected_by_the_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/password/confirm', ['password' => ['a']])
            ->assertSessionHasErrors('password');
    }

    public function test_the_terms_checkbox_without_a_published_terms_document_is_ignored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/compliance/accept', ['terms' => '1'])
            ->assertRedirect();
    }

    public function test_an_oversized_support_chat_transcript_is_rejected(): void
    {
        $transcript = array_fill(0, 101, ['role' => 'user', 'content' => 'Szia']);

        $this->post('/support/report', [
            'guest_email' => 'vendeg@example.com',
            'body' => 'Hiba',
            'chat_transcript' => json_encode($transcript),
        ])->assertSessionHasErrors('chat_transcript');

        $this->assertDatabaseCount('support_tickets', 0);
    }
}
