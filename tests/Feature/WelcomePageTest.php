<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_intro_with_register_and_login_links(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(__('pages.welcome.title'))
            ->assertSee(__('pages.welcome.about_title'))
            ->assertSee(route('register'), false)
            ->assertSee(route('login'), false);
    }

    public function test_a_logged_in_user_is_offered_the_home_page_instead(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee(__('pages.welcome.cta_home'))
            ->assertSee(route('home'), false)
            ->assertDontSee(__('pages.welcome.cta_title'));
    }

    public function test_a_guest_sees_the_showcase_carousel_in_the_chosen_language(): void
    {
        $this->withUnencryptedCookie('app_locale', 'de')->get('/')
            ->assertOk()
            ->assertSee('data-showcase-carousel', false)
            ->assertSee('images/showcase/de/monitors-desktop.webp', false)
            ->assertSee('images/showcase/de/status-mobile.webp', false)
            ->assertSee(__('pages.welcome.showcase_title', [], 'de'));
    }

    public function test_the_showcase_has_the_audit_slide_and_shows_each_caption_above_its_image(): void
    {
        $html = $this->withUnencryptedCookie('app_locale', 'de')->get('/')->assertOk()
            ->assertSee('images/showcase/de/monitor-audit-desktop.webp', false)
            ->assertSee('images/showcase/de/monitor-audit-mobile.webp', false)
            ->assertSee(__('pages.welcome.showcase_monitor_audit_title', [], 'de'))
            ->getContent();

        // Minden diánál a felirat (h3) a böngészőkeretes kép előtt áll.
        $this->assertSame(6, substr_count($html, 'class="showcase-caption"'));
        $this->assertSame(6, substr_count($html, 'class="showcase-browser"'));
        $this->assertLessThan(strpos($html, 'class="showcase-browser"'), strpos($html, 'class="showcase-caption"'));
    }

    public function test_the_showcase_has_no_separate_heading_block_above_the_slider(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('id="showcase-title"', false)
            ->assertSee('aria-label="'.e(__('pages.welcome.showcase_title')).'"', false);
    }

    public function test_a_logged_in_user_does_not_get_the_showcase_carousel(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertDontSee('data-showcase-carousel', false);
    }

    public function test_every_showcase_image_exists_for_every_supported_language(): void
    {
        foreach (config('language-selector.locales') as $locale) {
            foreach (['monitors', 'monitor', 'monitor-audit', 'alerts', 'status-pages', 'status'] as $page) {
                foreach (['desktop', 'mobile'] as $view) {
                    $this->assertFileExists(public_path("images/showcase/{$locale}/{$page}-{$view}.webp"));
                }
            }
        }
    }
}
