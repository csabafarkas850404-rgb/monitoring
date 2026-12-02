<?php

namespace Tests\Feature;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Services\LegalDocumentSanitizer;
use Database\Seeders\FaqSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaqSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_every_category_and_question_in_every_supported_locale(): void
    {
        $master = require database_path('seeders/faq/hu.php');
        $locales = config('language-selector.locales');

        $this->seed(FaqSeeder::class);

        $this->assertSame(array_keys($master), FaqCategory::orderBy('sort_order')->pluck('key')->all());
        $this->assertSame(array_sum(array_map(fn (array $category) => count($category['items']), $master)), FaqItem::count());

        foreach (FaqCategory::with('items')->get() as $category) {
            $this->assertEqualsCanonicalizing($locales, array_keys(array_filter($category->title)), "{$category->key}: title");

            foreach ($category->items as $item) {
                $this->assertEqualsCanonicalizing($locales, array_keys(array_filter($item->question)), "{$category->key}: question");
                $this->assertEqualsCanonicalizing($locales, array_keys(array_filter($item->answer)), "{$category->key}: answer");
            }
        }
    }

    public function test_every_locale_file_has_the_same_categories_and_questions_as_the_hungarian_master(): void
    {
        $translations = app(FaqSeeder::class)->loadTranslations();
        $master = $translations['hu'];

        foreach ($translations as $locale => $content) {
            $this->assertSame(array_keys($master), array_keys($content), "{$locale}: categories");

            foreach ($master as $categoryKey => $category) {
                $this->assertSame(array_keys($category['items']), array_keys($content[$categoryKey]['items']), "{$locale}.{$categoryKey}: questions");
            }
        }
    }

    public function test_fills_the_placeholders_from_the_current_configuration(): void
    {
        config(['location.discover_radius_km' => 42, 'chat.message_ttl_seconds' => 1800]);

        $this->seed(FaqSeeder::class);

        $category = FaqCategory::where('key', 'chat')->firstOrFail();
        $answer = $category->items()->get()->firstOrFail(fn (FaqItem $item) => str_contains($item->answer['en'], 'deleted automatically'));
        $this->assertStringContainsString('30 minutes', $answer->answer['en']);
        $this->assertStringContainsString('42 km', FaqCategory::where('key', 'general')->firstOrFail()->items()->first()->answer['en']);

        $texts = FaqItem::all()->flatMap(fn (FaqItem $item) => [...array_values($item->question), ...array_values($item->answer)]);
        $this->assertSame([], $texts->filter(fn (string $text) => preg_match('/:[a-z_]{3,}/', $text))->values()->all());
    }

    public function test_only_registration_activation_and_login_are_reportable_by_guests(): void
    {
        $this->seed(FaqSeeder::class);

        $this->assertEqualsCanonicalizing(['registration', 'activation', 'login'], FaqCategory::where('guest_reportable', true)->pluck('key')->all());
    }

    public function test_seeded_answers_survive_the_admin_html_sanitizer_unchanged(): void
    {
        $sanitizer = app(LegalDocumentSanitizer::class);

        $this->seed(FaqSeeder::class);

        foreach (FaqItem::all() as $item) {
            foreach ($item->answer as $locale => $answer) {
                $this->assertSame($answer, $sanitizer->sanitize($answer), "item {$item->id} ({$locale})");
            }
        }
    }

    public function test_does_not_overwrite_existing_faq_content(): void
    {
        FaqCategory::create(['key' => 'custom', 'title' => ['hu' => 'Saját', 'en' => 'Custom']]);

        $this->seed(FaqSeeder::class);

        $this->assertSame(['custom'], FaqCategory::pluck('key')->all());
        $this->assertSame(0, FaqItem::count());
    }

    public function test_public_faq_page_shows_the_seeded_content_right_after_seeding(): void
    {
        $this->withHeaders(['Accept-Language' => 'de'])->get('/faq')->assertSee(__('faq.empty', [], 'de'));

        $this->seed(FaqSeeder::class);

        $this->withHeaders(['Accept-Language' => 'de'])->get('/faq')
            ->assertOk()
            ->assertSee('Wie kann ich mich registrieren?');
    }

    public function test_page_names_in_the_answers_link_to_the_named_page(): void
    {
        $this->seed(FaqSeeder::class);

        $answer = FaqCategory::where('key', 'general')->firstOrFail()->items()->get()
            ->firstOrFail(fn (FaqItem $item) => str_contains($item->answer['en'], 'My remarks/complaints'))
            ->answer;

        $this->assertStringContainsString('<a href="/support/report"><strong>„Hibabejelentés”</strong></a>', $answer['hu']);
        $this->assertStringContainsString('<a href="/support/my-tickets"><strong>“My remarks/complaints”</strong></a>', $answer['en']);
    }
}
