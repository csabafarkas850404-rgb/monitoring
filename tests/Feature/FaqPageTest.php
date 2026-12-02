<?php

namespace Tests\Feature;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaqPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_renders_the_content_from_the_database(): void
    {

        $category = FaqCategory::create([
            'key' => 'discover',
            'title' => ['hu' => 'Felfedezés', 'en' => 'Discover'],
            'sort_order' => 1,
        ]);
        FaqItem::create([
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Hogyan matchelek valakivel?', 'en' => 'How do I match?'],
            'answer' => ['hu' => 'Kattints a szívecskére.', 'en' => 'Tap the heart icon.'],
        ]);

        $response = $this->withHeaders(['Accept-Language' => 'hu'])->get('/faq');

        $response->assertOk();
        $response->assertSee('Hogyan matchelek valakivel?');
        $response->assertSee('Kattints a szívecskére.', false);
    }

    public function test_editing_the_content_shows_up_on_the_page_immediately(): void
    {
        $category = FaqCategory::create([
            'key' => 'discover',
            'title' => ['hu' => 'Felfedezés', 'en' => 'Discover'],
        ]);
        $item = FaqItem::create([
            'faq_category_id' => $category->id,
            'question' => ['hu' => 'Régi kérdés?', 'en' => 'Old question?'],
            'answer' => ['hu' => 'Régi válasz.', 'en' => 'Old answer.'],
        ]);

        $this->withHeaders(['Accept-Language' => 'hu'])->get('/faq')->assertSee('Régi kérdés?');

        $item->update(['question' => ['hu' => 'Új kérdés?', 'en' => 'New question?']]);

        $this->withHeaders(['Accept-Language' => 'hu'])->get('/faq')
            ->assertSee('Új kérdés?')
            ->assertDontSee('Régi kérdés?');

        $item->delete();

        $this->withHeaders(['Accept-Language' => 'hu'])->get('/faq')->assertDontSee('Új kérdés?');
    }

    public function test_inactive_content_is_not_shown(): void
    {
        FaqCategory::create([
            'key' => 'draft-category',
            'title' => ['hu' => 'Piszkozat kategória', 'en' => 'Draft'],
            'is_active' => false,
        ]);

        $this->withHeaders(['Accept-Language' => 'hu'])->get('/faq')->assertDontSee('Piszkozat kategória');
    }

    public function test_index_shows_the_empty_state_without_any_content(): void
    {

        $response = $this->get('/faq');

        $response->assertOk();
        $response->assertSee(__('faq.empty'));
    }

    public function test_index_offers_the_search_field_and_a_topic_link_per_category(): void
    {
        FaqCategory::create(['key' => 'discover', 'title' => ['hu' => 'Felfedezés', 'en' => 'Discover']]);

        $response = $this->get('/faq');

        $response->assertOk();
        $response->assertSee('data-faq-search', false);
        $response->assertSee('href="#faq-discover"', false);
    }

    public function test_every_page_offers_the_language_selector_to_guests(): void
    {
        $this->get('/faq')
            ->assertOk()
            ->assertSee('id="footer-language-selector"', false);
    }
}
