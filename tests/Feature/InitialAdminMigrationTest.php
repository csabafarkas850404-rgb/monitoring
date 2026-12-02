<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialAdminMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function runInitialAdminMigration(): void
    {
        // A migráció 'testing' környezetben kimarad - itt kifejezetten az
        // éles viselkedést futtatjuk le.
        $this->app['env'] = 'production';

        $migration = require database_path('migrations/2026_09_25_145837_create_initial_admin_user.php');
        $migration->up();

        $this->app['env'] = 'testing';
    }

    public function test_it_creates_the_initial_superadmin_with_a_verified_email(): void
    {
        config()->set('auth.initial_admin', ['email' => 'admin@example.com', 'name' => 'Admin', 'password' => null]);

        $this->runInitialAdminMigration();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame(Role::Superadmin, $admin->role);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertNull($admin->password);
        $this->assertSame('HU', $admin->default_country_code);
    }

    public function test_it_promotes_an_already_registered_user_instead_of_duplicating_it(): void
    {
        config()->set('auth.initial_admin', ['email' => 'admin@example.com', 'name' => 'Admin', 'password' => 'secret-password']);
        User::factory()->create(['email' => 'admin@example.com', 'role' => Role::Regular]);

        $this->runInitialAdminMigration();

        $this->assertSame(1, User::where('email', 'admin@example.com')->count());
        $this->assertSame(Role::Superadmin, User::where('email', 'admin@example.com')->first()->role);
    }

    /**
     * Friss éles adatbázison még nincs jogi régió/ország - a kezdő adminnak
     * ekkor is el kell érnie a jogi admin felületet, különben nem tudná
     * felvenni őket.
     */
    public function test_the_initial_admin_can_reach_the_compliance_admin_without_any_legal_data(): void
    {
        $admin = User::factory()->admin()->create([
            'default_region_code' => null,
            'default_country_code' => null,
            'temp_region_code' => null,
        ]);

        $this->actingAs($admin)->get(route('legal-compliance.admin::index'))->assertOk();
    }
}
