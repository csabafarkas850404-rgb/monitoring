<?php

namespace Tests\Feature;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFaqControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_superadmin_cannot_access_the_faq_admin_screen(): void
    {
        $userAdmin = User::factory()->useradmin()->create();

        $response = $this->actingAs($userAdmin)->get('/admin/faq');

        $response->assertForbidden();
    }

    public function test_superadmin_can_create_a_category(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post('/admin/faq/categories', [
            'key' => 'billing',
            'title' => ['hu' => 'Számlázás', 'en' => 'Billing'],
            'guest_reportable' => '0',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.faq.index'));
        $this->assertDatabaseHas('faq_categories', ['key' => 'billing']);
    }

    public function test_superadmin_can_create_an_item_with_sanitized_html_answer(): void
    {
        $admin = User::factory()->admin()->create();
        $category = FaqCategory::create([
            'key' => 'billing',
            'title' => ['hu' => 'Számlázás', 'en' => 'Billing'],
        ]);

        $response = $this->actingAs($admin)->post(route('admin.faq.items.store', $category->id), [
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Hogyan mondom le?', 'en' => 'How do I cancel?'],
            'answer' => ['hu' => '<script>alert(1)</script><strong>Kattints ide</strong>', 'en' => '<strong>Click here</strong>'],
        ]);

        $response->assertRedirect(route('admin.faq.index'));
        $item = FaqItem::first();
        $this->assertNotNull($item);
        $this->assertStringNotContainsString('<script>', $item->answer['hu']);
        $this->assertStringContainsString('<strong>Kattints ide</strong>', $item->answer['hu']);
    }

    public function test_item_edit_form_offers_every_supported_locale_with_its_saved_text(): void
    {
        $admin = User::factory()->admin()->create();
        $category = FaqCategory::create([
            'key' => 'billing',
            'title' => ['hu' => 'Számlázás', 'en' => 'Billing'],
        ]);
        $item = FaqItem::create([
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Kérdés?', 'en' => 'Question?', 'de' => 'Frage?', 'fr' => 'Question ?', 'es' => '¿Pregunta?'],
            'answer' => ['hu' => 'Válasz.', 'en' => 'Answer.', 'de' => 'Antwort.', 'fr' => 'Réponse.', 'es' => 'Respuesta.'],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.faq.items.edit', $item->id));

        $response->assertOk();
        foreach (['fr' => 'Question ?', 'es' => '¿Pregunta?'] as $locale => $question) {
            $response->assertSee('name="question['.$locale.']"', false);
            $response->assertSee('value="'.e($question).'"', false);
            $response->assertSee('name="answer['.$locale.']"', false);
        }
    }
}
