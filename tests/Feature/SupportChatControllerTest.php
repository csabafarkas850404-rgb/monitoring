<?php

namespace Tests\Feature;

use App\Models\FaqCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A GYIK-chatbot (App\Services\SupportChatbotService) csak bejelentkezett
 * usereknek elérhető - vendégnek nincs AI-asszisztens szolgáltatása, csak a
 * "próbáld ki a GYIK-et" lista és az emailes ticket-form (lásd
 * App\Http\Controllers\SupportReportController, resources/js/support.js).
 */
class SupportChatControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        FaqCategory::create([
            'key' => 'discover',
            'title' => ['hu' => 'Felfedezés', 'en' => 'Discover'],
            'guest_reportable' => false,
        ]);

        $response = $this->post('/support/chat', [
            'category_key' => 'discover',
            'message' => 'Segítség!',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_a_logged_in_user_can_reach_the_chat_endpoint(): void
    {
        $category = FaqCategory::create([
            'key' => 'discover',
            'title' => ['hu' => 'Felfedezés', 'en' => 'Discover'],
            'guest_reportable' => false,
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/support/chat', [
            'category_key' => $category->key,
            'message' => 'Segítség!',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['reply']);
    }

    public function test_a_history_entry_longer_than_2000_characters_is_rejected(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/support/chat', [
            'message' => 'Segítség!',
            'history' => [
                ['role' => 'user', 'content' => str_repeat('a', 2001)],
            ],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('history.0.content');
    }
}
