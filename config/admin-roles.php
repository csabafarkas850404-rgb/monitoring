<?php

use App\Enums\Role;

return [

    /*
    |--------------------------------------------------------------------------
    | Admin oldal-jogosultságok role szerint
    |--------------------------------------------------------------------------
    |
    | Melyik role(ok) érik el az egyes admin-funkciókat (App\Enums\Role::
    | canAccessAdminPermission() nézi) - a Superadmin-t szándékosan nem kell
    | itt felsorolni, az mindig mindent elér (lásd az enum docblockját).
    |
    | Ezt a két kulcsot App\Http\Middleware\EnsureUserHasAdminPermission
    | (alias: admin.permission:<kulcs>) és resources/views/partials/
    | admin-nav.blade.php használja.
    */
    'permissions' => [
        'users' => [Role::UserAdmin],
        'billing' => [Role::BillingAdmin],
    ],

];
