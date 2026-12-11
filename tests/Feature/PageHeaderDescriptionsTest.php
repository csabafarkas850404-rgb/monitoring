<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A /monitors, /alert-channels, /status-pages és /profile oldal fejléce: cím, alatta magyarázó leírás, tágas változatban.
 */
class PageHeaderDescriptionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'monitors' => ['monitors.index', 'monitoring.dashboard.description'],
            'alert channels' => ['alert-channels.index', 'monitoring.channels.description'],
            'status pages' => ['status-pages.index', 'monitoring.status_page.description'],
            'profile' => ['profile.edit', 'profile.page_description'],
        ];
    }

    #[DataProvider('pages')]
    public function test_the_page_shows_its_description_under_the_title_in_the_spacious_header(string $route, string $descriptionKey): void
    {
        $this->actingAs(User::factory()->create())->get(route($route))
            ->assertOk()
            ->assertSee('page-header page-header--spacious', false)
            ->assertSee('page-header__description', false)
            ->assertSee(__($descriptionKey));
    }

    public function test_the_monitor_and_status_page_forms_use_the_spacious_form_section(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('monitors.create'))->assertOk()->assertSee('form-section--spacious', false);
        $this->actingAs($user)->get(route('status-pages.create'))->assertOk()->assertSee('form-section--spacious', false);
    }

    public function test_the_login_form_keeps_the_default_form_section_spacing(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('form-section--spacious', false);
    }
}
