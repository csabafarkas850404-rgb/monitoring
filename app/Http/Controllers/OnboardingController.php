<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOnboardingDetailsRequest;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A jelszavas (e-mailes) regisztráció utáni kötelező onboarding két lépése -
 * mindkettő a /profile oldaltól különálló aloldal:
 *
 * 1. személyes adatok (becenév, születési dátum, nem) - details();
 * 2. profilkép (feltöltött fotó vagy illusztrált avatar) - avatar().
 *
 * Amíg bármelyik hiányzik, az App\Http\Middleware\EnsureProfileIsComplete
 * minden más oldalról ide irányít (előbb az 1., aztán a 2. lépésre). A
 * profilképet a /profile oldal végpontjai mentik (ProfileController::
 * updateAvatar()/selectIllustratedAvatar()), az avatar-manager komponens
 * ugyanaz, mint a /profile oldalon.
 *
 * A születési dátum és a nem - a /profile oldalhoz hasonlóan - csak egyszer
 * adható meg: ha már megvan, az 1. lépés oldala tovább lép a következőre.
 */
class OnboardingController extends Controller
{
    public function details(Request $request): View|RedirectResponse
    {
        if ($request->user()->profile?->hasPersonalDetails()) {
            return redirect()->route('onboarding.avatar');
        }

        return view('onboarding.details', [
            'maxBirthdate' => now()->subYears(User::MINIMUM_AGE_YEARS)->toDateString(),
        ]);
    }

    public function storeDetails(StoreOnboardingDetailsRequest $request, ProfileService $profiles): RedirectResponse
    {
        $profiles->storeOnboardingDetails($request->user(), $request->validated());

        return redirect()->route('onboarding.avatar');
    }

    public function avatar(Request $request): View|RedirectResponse
    {
        $profile = $request->user()->profile;

        if (! $profile?->hasPersonalDetails()) {
            return redirect()->route('onboarding.details');
        }

        if ($profile->hasAvatar()) {
            return redirect()->route('home');
        }

        return view('onboarding.avatar', ['profile' => $profile]);
    }
}
