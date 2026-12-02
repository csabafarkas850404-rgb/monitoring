<?php

namespace App\Http\Controllers;

use App\Models\UserRegion;
use App\Services\AccessGateService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * A App\Http\Middleware\EnsureRegionSwitchCooldown által blokkolt userek
 * oldala - lásd ott a részletes indoklást. Ha valaki közvetlenül erre a
 * URL-re navigál, de nincs (már/még) blokkolva, egyszerűen a home-ra
 * irányítjuk, nem mutatjuk a blokkoló üzenetet feleslegesen.
 */
class RegionGuardController extends Controller
{
    public function show(AccessGateService $gates): View|RedirectResponse
    {
        $currentRegion = config('region-guard.region');
        $userRegion = UserRegion::where('user_id', auth()->id())->first();

        if (! $currentRegion || ! $userRegion || $userRegion->region_code === $currentRegion) {
            return redirect()->route('home');
        }

        $availableAt = $gates->regionSwitchAvailableAt($userRegion);

        if (now()->greaterThanOrEqualTo($availableAt)) {
            return redirect()->route('home');
        }

        return view('region-guard.blocked', compact('availableAt'));
    }
}
