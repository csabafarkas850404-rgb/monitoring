<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Az egységes hibaoldalak (resources/views/errors/*.blade.php): kódonkénti cím és szöveg, művelet-gombok.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_shows_the_branded_404_page(): void
    {
        $this->get('/nincs-ilyen-oldal')
            ->assertNotFound()
            ->assertSee(__('errors.404.title'))
            ->assertSee(__('errors.404.text'))
            ->assertSee(__('errors.home'));
    }

    public function test_an_admin_route_for_a_regular_user_shows_the_403_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.refunds.index'))
            ->assertForbidden()
            ->assertSee(__('errors.403.title'));
    }

    public function test_a_throttled_request_shows_the_429_page_with_the_retry_time(): void
    {
        $user = User::factory()->create();

        for ($report = 0; $report < 5; $report++) {
            $this->actingAs($user)->post('/support/report', []);
        }

        $response = $this->actingAs($user)->post('/support/report', []);

        $response->assertTooManyRequests()
            ->assertSee(__('errors.429.title'))
            ->assertDontSee(':time');
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_the_error_pages_render_standalone_without_the_app_layout(): void
    {
        $html = Blade::render("@include('errors.500')");

        $this->assertStringContainsString(__('errors.500.title'), $html);
        $this->assertStringContainsString('error-page__card', $html);
        // Önálló oldal: nincs benne a fő navigáció.
        $this->assertStringNotContainsString('app-navbar', $html);
    }

    public function test_every_error_page_has_a_title_and_a_text_in_all_languages(): void
    {
        foreach (['hu', 'en', 'de', 'fr', 'es', 'ar'] as $locale) {
            foreach ([403, 404, 419, 429, 500, 503] as $code) {
                $this->assertNotSame("errors.$code.title", __("errors.$code.title", [], $locale), "$locale/$code title");
                $this->assertNotSame("errors.$code.text", __("errors.$code.text", [], $locale), "$locale/$code text");
            }
        }
    }
}
