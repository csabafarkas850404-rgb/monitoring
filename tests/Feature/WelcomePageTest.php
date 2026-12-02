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

    public function test_a_logged_in_user_is_offered_the_discover_page_instead(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee(__('pages.welcome.cta_discover'))
            ->assertSee(route('discover.index'), false)
            ->assertDontSee(__('pages.welcome.cta_title'));
    }
}
