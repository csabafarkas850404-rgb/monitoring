<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paraméteres admin-gate a superadminnál szűkebb, config-vezérelt
 * role-oknak (lásd config/admin-roles.php, App\Enums\Role::
 * canAccessAdminPermission()) - pl. admin.permission:users a UserAdmin,
 * admin.permission:billing a BillingAdmin route-csoportjához. A
 * superadmin-only route-ok (a legtöbb admin/* csoport) továbbra is a
 * sima EnsureUserIsAdmin-t ('admin' alias) használják, változatlanul.
 */
class EnsureUserHasAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! Auth::check() || ! Auth::user()->role->canAccessAdminPermission($permission)) {
            abort(403);
        }

        return $next($request);
    }
}
