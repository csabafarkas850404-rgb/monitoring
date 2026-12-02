<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regressziós védőháló: minden, a bal admin menüben
 * (resources/views/partials/admin-nav.blade.php, config/admin-nav.php) szereplő route-ot
 * meglátogat egy Superadmin userrel, és leellenőrzi, hogy 200-at ad - ha egy
 * jövőbeli módosítás (route átnevezés, hiányzó view, hibás controller)
 * eltörne egy menüpontot, ez a teszt azonnal jelezné, nem csak akkor derülne
 * ki, ha valaki ténylegesen rákattint az admin felületen.
 */
class AdminNavLinksSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_admin_nav_routes_are_reachable(): void
    {
        $user = User::factory()->admin()->create();

        // Minden menüpont a config/admin-nav.php-ból (a bal menü, a
        // vezérlőpult csempéi és a csoport-oldalak egyetlen forrása) - egy új
        // menüpont így külön teszt-módosítás nélkül is ellenőrzésre kerül.
        $routes = collect(AdminNav::groups())
            ->flatMap(fn (array $group) => array_column($group['items'], 'route'))
            ->prepend('admin.dashboard')
            ->all();

        foreach ($routes as $routeName) {
            $url = route($routeName);
            $response = $this->actingAs($user)->get($url);

            $this->assertSame(
                200,
                $response->getStatusCode(),
                "Route [{$routeName}] ({$url}) returned {$response->getStatusCode()} instead of 200."
            );
        }
    }

    public function test_the_test_tools_group_is_hidden_in_production(): void
    {
        $this->assertArrayHasKey('test', AdminNav::groups());

        $this->app['env'] = 'production';

        $this->assertArrayNotHasKey('test', AdminNav::groups());
    }

    /**
     * A menü a config/admin-nav.php jogosultságai szerint szűr: egy
     * pénzügyi admin a pénzügyi menüpontokat látja, a Superadmin-only
     * naplókat nem.
     */
    public function test_the_sidebar_shows_only_the_items_a_billing_admin_may_open(): void
    {
        $billingAdmin = User::factory()->billingAdmin()->create();

        $response = $this->actingAs($billingAdmin)->get(route('admin.refunds.index'));

        $response->assertSee(route('admin.refunds.index'), false);
        $response->assertSee(route('admin.external-api-log.index'), false);
        $response->assertDontSee(route('admin.audit-logs.index'), false);
        $response->assertDontSee(route('admin.db-log.index'), false);
    }
}
