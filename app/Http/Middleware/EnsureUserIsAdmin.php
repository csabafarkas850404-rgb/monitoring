<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A superadmin-only admin/* route-ok elé (a UserAdmin/BillingAdmin
 * szűkebb jogkörű route-jaihoz lásd EnsureUserHasAdminPermission) - eddig
 * ezek csak 'auth'-hoz voltak kötve (bármelyik bejelentkezett user elérte
 * őket, lásd /admin/docs/deploy-production 0. pont). A users.role oszlop szándékosan
 * nincs tömegesen kitölthető (lásd App\Models\User) - csak
 * AdminUserController::updateRole()-lal vagy php artisan admin:set-role-lal
 * állítható.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check() || Auth::user()->role !== Role::Superadmin) {
            abort(403);
        }

        return $next($request);
    }
}
