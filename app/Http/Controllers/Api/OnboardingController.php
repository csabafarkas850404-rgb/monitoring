<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOnboardingDetailsRequest;
use App\Http\Resources\OnboardingResource;
use App\Models\Profile;
use App\Services\ProfileService;
use Illuminate\Http\Request;

/**
 * A regisztráció utáni kötelező onboarding a mobil API-n (a webes
 * OnboardingController megfelelője): az állapot lekérése és az 1. lépés (becenév,
 * születési dátum, nem) mentése. A 2. lépés (profilkép) az Api\ProfileController
 * avatar-végpontjaival történik. Amíg a profil nem kész, a funkció-végpontok
 * 403 profile_incomplete hibát adnak; az onboarding és a profil végpontjai
 * ettől mentesek.
 */
class OnboardingController extends Controller
{
    /**
     * Olvasás a profil-cache-ből (lásd Api\ProfileController::show()).
     */
    public function show(Request $request): OnboardingResource
    {
        $user = $request->user();
        $user->setRelation('profile', Profile::cachedByUserId($user->id));

        return new OnboardingResource($user);
    }

    /**
     * Idempotens: ha a személyes adatok már megvannak, nem ír (a nem és a
     * születési dátum utólag nem módosítható), és a jelenlegi állapotot adja.
     */
    public function storeDetails(StoreOnboardingDetailsRequest $request, ProfileService $profiles): OnboardingResource
    {
        $user = $request->user();

        $profiles->storeOnboardingDetails($user, $request->validated());

        return new OnboardingResource($user->load('profile'));
    }
}
