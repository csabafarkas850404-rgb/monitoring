<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOnboardingDetailsRequest;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A jelszavas (e-mailes) regisztráció utáni kötelező onboarding: személyes
 * adatok (becenév, születési dátum) - a /profile oldaltól különálló aloldal.
 *
 * Amíg hiányzik, az App\Http\Middleware\EnsureProfileIsComplete minden más
 * oldalról ide irányít. A profilkép opcionális, a /profile oldalon tölthető fel.
 *
 * A születési dátum - a /profile oldalhoz hasonlóan - csak egyszer adható meg:
 * ha már megvan, az oldal a kezdőlapra lép.
 */
class OnboardingController extends Controller
{
    public function details(Request $request): View|RedirectResponse
    {
        if ($request->user()->profile?->hasPersonalDetails()) {
            return redirect()->route('home');
        }

        return view('onboarding.details', [
            'maxBirthdate' => now()->subYears(User::MINIMUM_AGE_YEARS)->toDateString(),
        ]);
    }

    public function storeDetails(StoreOnboardingDetailsRequest $request, ProfileService $profiles): RedirectResponse
    {
        $profiles->storeOnboardingDetails($request->user(), $request->validated());

        return redirect()->route('home');
    }
}
