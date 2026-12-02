<?php

namespace Tests\Feature\Admin;

use App\Models\FaqCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFaqControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_category_can_be_updated_without_changing_its_key(): void
    {
        $category = FaqCategory::create([
            'key' => 'billing',
            'title' => ['hu' => 'Számlázás', 'en' => 'Billing'],
            'guest_reportable' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.faq.categories.update', $category), [
                'key' => 'billing',
                'title' => ['hu' => 'Számlázás és fizetés', 'en' => 'Billing and payment'],
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.faq.index'));

        $this->assertSame('Számlázás és fizetés', $category->fresh()->title['hu']);
    }
}
