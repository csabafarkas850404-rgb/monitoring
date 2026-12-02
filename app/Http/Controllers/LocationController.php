<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListCitiesRequest;
use App\Http\Requests\SetManualLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Services\UserLocationService;
use App\Support\Cities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A böngésző Geolocation API-jából (resources/js/app.js
 * initLocationHeartbeat()) rendszeresen beküldött koordináta fogadása - a
 * tényleges DB-írás gyakoriságát (min. 5 perc, és csak >=1km elmozdulásnál)
 * App\Services\UserLocationService::recordLocation() dönti el, ez a
 * végpont csak validál és delegál.
 *
 * A Platinum csomag kézi helyzet-választója (Értesítések oldal, lásd
 * resources/views/notifications/index.blade.php) is ide küld: egy listás
 * város (App\Support\Cities) lesz a user helyzete, amíg vissza nem állítja.
 */
class LocationController extends Controller
{
    public function update(UpdateLocationRequest $request, UserLocationService $userLocationService): JsonResponse
    {
        $validated = $request->validated();

        $updated = $userLocationService->recordLocation(
            auth()->user(),
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            (bool) ($validated['explicit'] ?? false),
        );

        return response()->json(['updated' => $updated]);
    }

    /**
     * Egy támogatott ország választható városai (resources/js/
     * manual-location.js tölti be országváltáskor).
     */
    public function cities(ListCitiesRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(['cities' => Cities::forCountry($validated['country'])]);
    }

    public function setManual(SetManualLocationRequest $request, UserLocationService $userLocationService): RedirectResponse
    {
        $validated = $request->validated();

        $city = $userLocationService->setManualCity($request->user(), (int) $validated['city_id']);

        return redirect()->route('notifications.index')
            ->with('success', __('account.manual_location_saved', ['city' => $city['name']]));
    }

    /**
     * Csomagtól függetlenül elérhető: egy lejárt Platinum után is vissza
     * lehessen állni a valódi helyzetre (a következő GPS-heartbeat amúgy is
     * visszaállítaná, lásd UserLocationService::recordLocation()).
     */
    public function clearManual(Request $request, UserLocationService $userLocationService): RedirectResponse
    {
        $userLocationService->clearManualLocation($request->user());

        return redirect()->route('notifications.index')->with('success', __('account.manual_location_reset_done'));
    }
}
