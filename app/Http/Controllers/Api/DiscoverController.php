<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDiscoverFilterRequest;
use App\Http\Resources\DiscoverCandidateResource;
use App\Http\Resources\DiscoverFilterResource;
use App\Http\Resources\LikeQuotaResource;
use App\Models\Profile;
use App\Services\DiscoverService;
use App\Services\LikeQuotaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A Felfedezés a mobil API-n (a webes DiscoverController megfelelője): a szűrő
 * lekérése és mentése, és a jelöltlista. A szűrési szabályok közösek
 * (App\Services\DiscoverService).
 */
class DiscoverController extends Controller
{
    public function showFilter(Request $request): DiscoverFilterResource
    {
        $profile = Profile::cachedByUserId($request->user()->id) ?? new Profile;

        return new DiscoverFilterResource($profile->discoverFilter());
    }

    /**
     * A szélső értékek (18-99 év, a globális sugár) "nincs korlát"-ot jelentenek,
     * ezeket NULL-ként tároljuk - lásd a webes DiscoverController::updateFilter().
     */
    public function updateFilter(UpdateDiscoverFilterRequest $request): DiscoverFilterResource
    {
        $validated = $request->validated();
        $maxDistance = Profile::filterDistanceMax();

        $profile = $request->user()->profile()->firstOrNew();
        $profile->user_id = $request->user()->id;
        $profile->looking_for = $validated['looking_for'];
        $profile->discover_age_min = $validated['age_min'] > Profile::FILTER_AGE_MIN ? $validated['age_min'] : null;
        $profile->discover_age_max = $validated['age_max'] < Profile::FILTER_AGE_MAX ? $validated['age_max'] : null;
        // A felületen csak a maximum állítható; a minimum mindig 0 (nincs alsó korlát).
        $profile->discover_distance_min_km = null;
        $profile->discover_distance_max_km = $validated['distance_max'] < $maxDistance ? $validated['distance_max'] : null;
        $profile->save();

        return new DiscoverFilterResource($profile->discoverFilter());
    }

    /**
     * A lehetséges matchek: a Felfedezés mostani kártyái, véletlen
     * sorrendben, legfeljebb config('location.discover_max_candidates')
     * darab. NINCS lapozás: nincs "átugrás", a már lájkolt, matchelt és
     * letiltott userek kiesnek, a többi minden híváskor újra sorsolódik - egy
     * újabb hívás a következő köteg. Ha a usernek nincs tárolt koordinátája,
     * a lista üres és a meta.location_required igaz (a helyzet beküldése után
     * újrahívható). A meta.like_quota a havi lájk-keret állapota.
     */
    public function index(Request $request, DiscoverService $discoverService, LikeQuotaService $likeQuota): AnonymousResourceCollection
    {
        $user = $request->user();
        $cards = $discoverService->candidateCards($user->id);

        return DiscoverCandidateResource::collection($cards ?? collect())->additional([
            'meta' => [
                'location_required' => $cards === null,
                'like_quota' => LikeQuotaResource::make($likeQuota->snapshot($user))->resolve(),
            ],
        ]);
    }
}
