<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminGuideControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.guides.first-steps'))->assertForbidden();
    }

    public function test_each_guide_renders_its_sections(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['first-steps', 'countries', 'advertising'] as $guide) {
            $response = $this->actingAs($admin)->get(route('admin.guides.'.$guide))->assertOk();

            foreach (__('admin-guides.guides.'.$guide.'.sections') as $section) {
                $response->assertSee($section['title']);
            }
        }
    }
}
