<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminNav;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Egy admin-navigációs csoport (lásd config/admin-nav.php) áttekintő oldala
 * - ugyanazokkal a csempékkel, mint amik korábban a /admin (resources/views/admin/
 * dashboard.blade.php) oldalon egyenként, csoportosítva jelentek meg. A
 * breadcrumb "csoport" linkje (resources/views/components/admin-breadcrumb.blade.php)
 * ide mutat minden egyes admin oldalról.
 *
 * SZÁNDÉKOSAN csak 'auth' middleware a route-on (routes/web.php) - a
 * tényleges jogosultság-szűrés item-szinten történik
 * (AdminNav::visibleItems()), mert egy csoporton belül eltérő gate-ű itemek
 * is lehetnek (pl. "accounts": a Felhasználók permission:users, a másik 3
 * item superadmin - lásd a config docblockját).
 */
class AdminGroupController extends Controller
{
    public function show(string $group): View
    {
        if (! array_key_exists($group, AdminNav::groups())) {
            throw new NotFoundHttpException;
        }

        $items = AdminNav::visibleItems(auth()->user(), $group);

        abort_if($items === [], 403);

        return view('admin.group.show', [
            'groupKey' => $group,
            'group' => AdminNav::groups()[$group],
            'items' => $items,
        ]);
    }
}
