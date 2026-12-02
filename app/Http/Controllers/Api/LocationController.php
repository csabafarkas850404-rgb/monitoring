<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubscriptionPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiSetManualLocationRequest;
use App\Http\Requests\ListCitiesRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Http\Resources\CityResource;
use App\Http\Resources\LocationStateResource;
use App\Http\Resources\LocationUpdateResource;
use App\Services\UserLocationService;
use App\Support\Cities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * A user helyzete a mobil API-n (a webes LocationController megfelelője): a
 * GPS-koordináta beküldése, és a Platinum csomag kézi helyzet-választója. A
 * tényleges DB-írás gyakoriságát (min. 5 perc, >= 1 km elmozdulás) a közös
 * App\Services\UserLocationService::recordLocation() dönti el.
 */
class LocationController extends Controller
{
    /**
     * A kézi helyzet állapota: a kézzel választott város (ha van), és hogy a
     * csomag engedi-e a kézi választást.
     */
    public function show(Request $request, UserLocationService $userLocationService): LocationStateResource
    {
        $user = $request->user();
        $cityId = $userLocationService->manualCityId($user);

        return new LocationStateResource([
            'manual_city' => $cityId === null ? null : Cities::find($cityId),
            'manual_location_allowed' => SubscriptionPlan::cachedForUser($user)->canChangeLocation(),
        ]);
    }

    /**
     * Az app rendszeresen (és a "Helyzet megosztása" gomb után explicit: true
     * jelzéssel) küldi. A válasz 'updated' mezője hamis, ha a küszöbök miatt
     * nem történt írás - ez nem hiba.
     */
    public function update(UpdateLocationRequest $request, UserLocationService $userLocationService): LocationUpdateResource
    {
        $validated = $request->validated();

        $updated = $userLocationService->recordLocation(
            $request->user(),
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            (bool) ($validated['explicit'] ?? false),
        );

        return new LocationUpdateResource(['updated' => $updated]);
    }

    /**
     * Egy támogatott ország választható városai (?country=HU).
     */
    public function cities(ListCitiesRequest $request): AnonymousResourceCollection
    {
        return CityResource::collection(Cities::forCountry($request->validated('country')));
    }

    /**
     * Csak Platinum csomaggal (csomag nélkül 403 plan_required, link nélkül).
     * Ismeretlen városra 422 (city_id).
     */
    public function setManual(ApiSetManualLocationRequest $request, UserLocationService $userLocationService): LocationStateResource
    {
        $city = $userLocationService->setManualCity($request->user(), (int) $request->validated('city_id'));

        return new LocationStateResource(['manual_city' => $city, 'manual_location_allowed' => true]);
    }

    /**
     * Csomagtól függetlenül elérhető: egy lejárt Platinum után is vissza lehessen
     * állni a valódi helyzetre. Idempotens.
     */
    public function clearManual(Request $request, UserLocationService $userLocationService): Response
    {
        $userLocationService->clearManualLocation($request->user());

        return response()->noContent();
    }
}
