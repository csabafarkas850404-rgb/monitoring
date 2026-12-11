<?php

namespace Tests\Feature;

use App\Models\Monitor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A főmenü: nincs külön "Monitorok" menüpont (a /home a monitorlistára irányít), a Főoldal pedig a
 * monitor-oldalakon is aktív.
 */
class MainNavigationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A főmenü (<nav>) HTML-je.
     */
    private function navigation(string $html): string
    {
        preg_match('#<nav class="navbar app-navbar".*?</nav>#s', $html, $matches);

        return $matches[0] ?? '';
    }

    public function test_the_logged_in_menu_has_no_separate_monitors_item(): void
    {
        $user = User::factory()->create();

        $nav = $this->navigation($this->actingAs($user)->get('/account')->assertOk()->getContent());

        $this->assertStringContainsString(route('home'), $nav);
        $this->assertStringContainsString(route('alert-channels.index'), $nav);
        $this->assertStringContainsString(route('status-pages.index'), $nav);
        $this->assertStringNotContainsString('href="'.route('monitors.index').'"', $nav);
    }

    public function test_the_home_item_is_active_on_the_monitor_pages(): void
    {
        $user = User::factory()->create();
        $monitor = Monitor::factory()->for($user)->create();

        foreach ([route('monitors.index'), route('monitors.create'), route('monitors.show', $monitor)] as $url) {
            $nav = $this->navigation($this->actingAs($user)->get($url)->assertOk()->getContent());

            $this->assertMatchesRegularExpression('#class="nav-link app-nav-link\s+active\s*"\s+aria-current="page"\s+href="'.preg_quote(route('home'), '#').'"#', $nav, $url);
        }
    }

    public function test_the_home_item_is_not_active_on_other_pages(): void
    {
        $nav = $this->navigation($this->actingAs(User::factory()->create())->get(route('alert-channels.index'))->assertOk()->getContent());

        $this->assertDoesNotMatchRegularExpression('#class="nav-link app-nav-link\s+active\s*"[^>]*href="'.preg_quote(route('home'), '#').'"#', $nav);
    }
}
