<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

/**
 * Az admin "Útmutatók" oldalai - statikus, fordítás-fájlból
 * (lang/{hu,en}/admin-guides.php) épülő, lépésenkénti leírások: első
 * lépések kirakás után, országok megnyitása (Cloudflare), reklámozás. A
 * route-ok (routes/web.php admin.guides.*) a 'guide' paramétert
 * route-default-ként adják át, így az admin menü (config/admin-nav.php)
 * paraméter nélküli route-nevekkel hivatkozhat rájuk.
 */
class AdminGuideController extends Controller
{
    public const array GUIDES = ['first-steps', 'countries', 'advertising'];

    public function show(string $guide): View
    {
        abort_unless(in_array($guide, self::GUIDES, true), 404);

        return view('admin.guides.show', [
            'guideKey' => $guide,
            'guide' => __('admin-guides.guides.'.$guide),
            'guides' => collect(self::GUIDES)->mapWithKeys(fn (string $key) => [$key => __('admin-guides.guides.'.$key)]),
        ]);
    }
}
