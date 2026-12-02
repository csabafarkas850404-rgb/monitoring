<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDiscoverFilterRequest;
use App\Models\Profile;
use App\Services\DiscoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DiscoverController extends Controller
{
    /**
     * A "Felfedezés" aloldal (kártyás nézet, lásd
     * resources/views/discover/index.blade.php) - az adatokat a kliens
     * (resources/js/discover.js) a list() végponton keresztül tölti be. A
     * szűrő mentett állapota a profil-cache-ből jön (külön olvasás nélkül);
     * amíg a user nem mentett szűrőt, a kliens elsőként azt nyitja meg.
     */
    public function index(): View
    {
        $profile = Profile::cachedByUserId(auth()->id()) ?? new Profile;

        return view('discover.index', [
            'filter' => $profile->discoverFilter(),
            'ageBounds' => ['min' => Profile::FILTER_AGE_MIN, 'max' => Profile::FILTER_AGE_MAX],
            'distanceMax' => Profile::filterDistanceMax(),
        ]);
    }

    /**
     * A Felfedezés szűrőjének mentése: kit keres a user (a profil
     * looking_for mezője - ugyanez a kölcsönös preferencia-szűrés alapja,
     * lásd DiscoverService::compatibleUsers()), korhatár-tartomány és legnagyobb távolság.
     * A szélső értékek (18-99 év, a globális sugár) "nincs korlát",
     * ezeket NULL-ként tároljuk.
     */
    public function updateFilter(UpdateDiscoverFilterRequest $request): JsonResponse
    {
        $maxDistance = Profile::filterDistanceMax();

        $validated = $request->validated();

        $profile = $request->user()->profile()->firstOrNew();
        $profile->user_id = $request->user()->id;
        $profile->looking_for = $validated['looking_for'];
        $profile->discover_age_min = $validated['age_min'] > Profile::FILTER_AGE_MIN ? $validated['age_min'] : null;
        $profile->discover_age_max = $validated['age_max'] < Profile::FILTER_AGE_MAX ? $validated['age_max'] : null;
        // A felületen csak a maximum állítható; a minimum mindig 0 (nincs alsó korlát).
        $profile->discover_distance_min_km = null;
        $profile->discover_distance_max_km = $validated['distance_max'] < $maxDistance ? $validated['distance_max'] : null;
        $profile->save();

        return response()->json(['filter' => $profile->discoverFilter()]);
    }

    /**
     * A lehetséges matchek listája - a szűrési szabályok (távolság, már
     * matchelt/letiltott userek, felfüggesztés, kölcsönös preferencia) a
     * DiscoverService::candidates()-ben vannak, mert a match-végpont
     * (MatchController::store()) ugyanezekkel ellenőriz.
     *
     * Ha a bejelentkezett usernek NINCS tárolt koordinátája (pl. megtagadta a
     * böngésző geolocation engedélyt), szándékosan üres listát adunk vissza
     * (`location_required: true`) - nem esünk vissza a szűretlen listára.
     * Ugyanígy, akinek nincs koordinátája, az a nearby-listában sem
     * szerepelhet, tehát mások listájából is automatikusan kimarad.
     */
    public function list(DiscoverService $discoverService): JsonResponse
    {
        $cards = $discoverService->candidateCards(auth()->id());

        if ($cards === null) {
            return response()->json(['users' => [], 'location_required' => true]);
        }

        return response()->json(['users' => $cards]);
    }
}
