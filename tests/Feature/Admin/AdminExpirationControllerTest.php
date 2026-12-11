<?php

namespace Tests\Feature\Admin;

use App\Models\Expiration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminExpirationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.expirations.index'))->assertForbidden();
    }

    public function test_an_admin_can_add_edit_and_delete_a_manual_item(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.expirations.store'), [
            'name' => 'oninflo.hu domain',
            'category' => 'domain',
            'expires_on' => '2027-03-01',
            'notes' => 'Megújítás a regisztrátornál',
        ])->assertRedirect(route('admin.expirations.index'));

        $expiration = Expiration::sole();
        $this->actingAs($admin)->get(route('admin.expirations.index'))->assertOk()->assertSee('oninflo.hu domain');

        $this->actingAs($admin)->put(route('admin.expirations.update', $expiration), [
            'name' => 'oninflo.hu domain',
            'category' => 'domain',
            'expires_on' => '2028-03-01',
        ])->assertRedirect(route('admin.expirations.index'));
        $this->assertSame('2028-03-01', $expiration->fresh()->expires_on->toDateString());

        $this->actingAs($admin)->delete(route('admin.expirations.destroy', $expiration))->assertRedirect(route('admin.expirations.index'));
        $this->assertDatabaseCount('expirations', 0);
    }

    public function test_an_automatic_item_cannot_be_edited_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $expiration = Expiration::factory()->create();
        $expiration->auto_key = 'tls:monitoring.example.com';
        $expiration->save();

        $this->actingAs($admin)->get(route('admin.expirations.edit', $expiration))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.expirations.destroy', $expiration))->assertForbidden();
        $this->assertDatabaseCount('expirations', 1);
    }
}
