<?php

namespace Tests\Feature\LegalCompliance;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicDocumentsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_logged_in_user_sees_the_link_to_their_acceptance_history(): void
    {
        $this->actingAs(User::factory()->create())->get(route('legal-compliance::documents'))
            ->assertOk()
            ->assertSee(route('legal-compliance::history'), false);
    }

    public function test_a_guest_does_not_see_the_acceptance_history_link(): void
    {
        $this->get(route('legal-compliance::documents'))
            ->assertOk()
            ->assertDontSee(route('legal-compliance::history'), false);
    }
}
