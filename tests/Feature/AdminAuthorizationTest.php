<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\QrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * App\Http\Middleware\EnsureUserIsAdmin (superadmin-only route-ok) és
 * App\Http\Middleware\EnsureUserHasAdminPermission (config-vezérelt,
 * role-onkénti route-ok, lásd config/admin-roles.php) lefedése az ÖSSZES
 * admin/* route csoporton - a /admin/docs/deploy-production 0. pontjának blokkolója
 * volt, hogy ezek korábban csak 'auth'-hoz voltak kötve (bármelyik
 * bejelentkezett user elérte őket).
 */
class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Superadmin-only route-ok - Role::UserAdmin és Role::BillingAdmin is
     * 403-at kap rájuk, csak Role::Superadmin éri el őket.
     *
     * @return array<string, array{0: string}>
     */
    public static function superadminOnlyRoutes(): array
    {
        return [
            'audit-logs' => ['/admin/audit-logs'],
            'reports' => ['/admin/reports'],
            'compliance' => ['/admin/compliance'],
            'dynamodb-log' => ['/admin/dynamodb-log'],
            'request-log' => ['/admin/request-log'],
            'notifications' => ['/admin/notifications'],
            'faq' => ['/admin/faq'],
            'support-tickets' => ['/admin/support-tickets'],
            'docs' => ['/admin/docs'],
            'docs-page' => ['/admin/docs/deploy-local'],
        ];
    }

    /**
     * admin.permission:users route-ok - Superadmin ÉS UserAdmin éri el,
     * BillingAdmin és Regular 403-at kap.
     *
     * @return array<string, array{0: string}>
     */
    public static function userAdminRoutes(): array
    {
        return [
            'users' => ['/admin/users'],
        ];
    }

    /**
     * admin.permission:billing route-ok - Superadmin ÉS BillingAdmin éri
     * el, UserAdmin és Regular 403-at kap.
     *
     * @return array<string, array{0: string}>
     */
    public static function billingAdminRoutes(): array
    {
        return [
            'refunds' => ['/admin/refunds'],
            'reconciliation' => ['/admin/reconciliation'],
            'payout-reconciliation' => ['/admin/payout-reconciliation'],
            'aws-cost' => ['/admin/aws-cost'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function allAdminRoutes(): array
    {
        return array_merge(
            self::superadminOnlyRoutes(),
            self::userAdminRoutes(),
            self::billingAdminRoutes(),
        );
    }

    #[DataProvider('allAdminRoutes')]
    public function test_a_guest_is_redirected_to_login(string $uri): void
    {
        $this->get($uri)->assertRedirect(route('login'));
    }

    #[DataProvider('allAdminRoutes')]
    public function test_a_regular_user_is_forbidden(string $uri): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get($uri)->assertForbidden();
    }

    #[DataProvider('allAdminRoutes')]
    public function test_a_superadmin_is_not_forbidden(string $uri): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get($uri)->assertOk();
    }

    #[DataProvider('superadminOnlyRoutes')]
    public function test_a_useradmin_is_forbidden_on_superadmin_only_routes(string $uri): void
    {
        $useradmin = User::factory()->useradmin()->create();

        $this->actingAs($useradmin)->get($uri)->assertForbidden();
    }

    #[DataProvider('superadminOnlyRoutes')]
    public function test_a_billing_admin_is_forbidden_on_superadmin_only_routes(string $uri): void
    {
        $billingAdmin = User::factory()->billingAdmin()->create();

        $this->actingAs($billingAdmin)->get($uri)->assertForbidden();
    }

    #[DataProvider('userAdminRoutes')]
    public function test_a_useradmin_is_not_forbidden_on_user_admin_routes(string $uri): void
    {
        $useradmin = User::factory()->useradmin()->create();

        $this->actingAs($useradmin)->get($uri)->assertOk();
    }

    #[DataProvider('userAdminRoutes')]
    public function test_a_billing_admin_is_forbidden_on_user_admin_routes(string $uri): void
    {
        $billingAdmin = User::factory()->billingAdmin()->create();

        $this->actingAs($billingAdmin)->get($uri)->assertForbidden();
    }

    #[DataProvider('billingAdminRoutes')]
    public function test_a_billing_admin_is_not_forbidden_on_billing_routes(string $uri): void
    {
        $billingAdmin = User::factory()->billingAdmin()->create();

        $this->actingAs($billingAdmin)->get($uri)->assertOk();
    }

    #[DataProvider('billingAdminRoutes')]
    public function test_a_useradmin_is_forbidden_on_billing_routes(string $uri): void
    {
        $useradmin = User::factory()->useradmin()->create();

        $this->actingAs($useradmin)->get($uri)->assertForbidden();
    }

    public function test_a_superadmin_can_change_another_users_role(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/role", ['role' => Role::UserAdmin->value]);

        $response->assertRedirect();
        $this->assertSame(Role::UserAdmin, $target->fresh()->role);
    }

    public function test_a_useradmin_can_promote_a_regular_user_to_useradmin(): void
    {
        $useradmin = User::factory()->useradmin()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($useradmin)->post("/admin/users/{$target->id}/role", ['role' => Role::UserAdmin->value]);

        $response->assertRedirect();
        $this->assertSame(Role::UserAdmin, $target->fresh()->role);
    }

    public function test_a_useradmin_cannot_grant_superadmin_or_billing_admin_roles(): void
    {
        $useradmin = User::factory()->useradmin()->create();
        $target = User::factory()->create();

        foreach ([Role::Superadmin, Role::BillingAdmin] as $role) {
            $this->actingAs($useradmin)->post("/admin/users/{$target->id}/role", ['role' => $role->value])
                ->assertRedirect()
                ->assertSessionHas('error');
        }

        $this->assertSame(Role::Regular, $target->fresh()->role);
    }

    public function test_a_useradmin_cannot_change_the_role_of_a_superadmin_or_billing_admin(): void
    {
        $useradmin = User::factory()->useradmin()->create();

        foreach ([User::factory()->admin()->create(), User::factory()->billingAdmin()->create()] as $target) {
            $original = $target->role;

            $this->actingAs($useradmin)->post("/admin/users/{$target->id}/role", ['role' => Role::Regular->value])
                ->assertSessionHas('error');

            $this->assertSame($original, $target->fresh()->role);
        }
    }

    public function test_a_useradmin_cannot_impersonate_or_delete_an_admin_account(): void
    {
        $useradmin = User::factory()->useradmin()->create();
        $superadmin = User::factory()->admin()->create();

        $this->actingAs($useradmin)->post("/admin/users/{$superadmin->id}/impersonate")->assertSessionHas('error');
        $this->assertSame($useradmin->id, auth()->id());

        $this->actingAs($useradmin)->post("/admin/users/{$superadmin->id}/destroy")->assertSessionHas('error');
        $this->assertNotNull($superadmin->fresh());
        $this->assertNull($superadmin->fresh()->deleted_at);
    }

    public function test_a_useradmin_can_still_impersonate_a_regular_user(): void
    {
        $useradmin = User::factory()->useradmin()->create();
        $regular = User::factory()->create();

        $this->actingAs($useradmin)->post("/admin/users/{$regular->id}/impersonate")->assertRedirect(route('home'));
        $this->assertSame($regular->id, auth()->id());
    }

    public function test_a_billing_admin_cannot_change_a_users_role(): void
    {
        $billingAdmin = User::factory()->billingAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($billingAdmin)->post("/admin/users/{$target->id}/role", ['role' => Role::UserAdmin->value])->assertForbidden();
        $this->assertSame(Role::Regular, $target->fresh()->role);
    }

    public function test_an_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$admin->id}/role", ['role' => Role::Regular->value]);

        $response->assertRedirect();
        $this->assertSame(Role::Superadmin, $admin->fresh()->role);
    }

    public function test_updating_role_rejects_an_invalid_value(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->post("/admin/users/{$target->id}/role", ['role' => 99])->assertSessionHasErrors('role');
    }

    public function test_admin_set_role_command_sets_the_role(): void
    {
        $user = User::factory()->create();

        $this->artisan('admin:set-role', ['email' => $user->email, 'role' => (string) Role::Superadmin->value])->assertSuccessful();

        $this->assertSame(Role::Superadmin, $user->fresh()->role);
    }

    public function test_admin_set_role_command_fails_for_an_unknown_email(): void
    {
        $this->artisan('admin:set-role', ['email' => 'nincs-ilyen@example.com', 'role' => '1'])->assertFailed();
    }

    public function test_admin_set_role_command_fails_for_an_invalid_role(): void
    {
        $user = User::factory()->create();

        $this->artisan('admin:set-role', ['email' => $user->email, 'role' => '99'])->assertFailed();
    }

    public function test_a_superadmin_never_reaches_the_daily_qr_invitation_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $qrService = app(QrService::class);

        for ($i = 0; $i < 5; $i++) {
            $qrService->generateForUser($admin);
        }

        $this->assertFalse($qrService->hasReachedDailyLimit($admin));
    }
}
