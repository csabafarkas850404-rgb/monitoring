<?php

namespace App\Http\Controllers;

use App\Enums\IllustratedAvatar;
use App\Exceptions\AvatarUploadFailedException;
use App\Http\Requests\SelectIllustratedAvatarRequest;
use App\Http\Requests\UpdateAvatarRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\Profile;
use App\Models\User;
use App\Services\AvatarService;
use App\Services\ProfileService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * A /profile a regisztráció utáni kötelező onboarding-lépés (nem
     * kitöltött profil esetén ide irányít az EnsureProfileIsComplete
     * middleware), de a profil kitöltése után is elérhető marad - ez az
     * önálló oldal a profilkép (és a nem) kezelésére, elkülönítve a
     * fiókbeállításoktól (/account).
     *
     * A születési dátum az első mentésig még csak a session-ben van (lásd
     * Profile::SESSION_BIRTHDATE_KEY) - ilyenkor azt mutatjuk. Ha sehol
     * sincs (pl. a session közben lejárt), a nézet szerkeszthető mezőt ad,
     * különben a user sosem tudná megadni.
     */
    public function edit(): View
    {
        $profile = auth()->user()->profile;
        $pendingBirthdate = session(Profile::SESSION_BIRTHDATE_KEY);

        return view('profile.edit', [
            'profile' => $profile,
            'birthdate' => $profile?->birthdate ?? ($pendingBirthdate ? CarbonImmutable::parse($pendingBirthdate) : null),
            'maxBirthdate' => now()->subYears(User::MINIMUM_AGE_YEARS)->toDateString(),
        ]);
    }

    /**
     * A regisztrációkor bekért születési dátum a session-ben várta ezt a
     * mentést (lásd Profile::SESSION_BIRTHDATE_KEY,
     * App\Http\Controllers\Auth\RegisterController és
     * App\Http\Controllers\Auth\SocialLoginController) - itt íródik be
     * véglegesen a Profile-ba, a nemmel együtt. A "kit keresel" nem itt
     * állítható: az a Felfedezés szűrőjének része (DiscoverController::
     * updateFilter()).
     *
     * A nem - a születési dátumhoz hasonlóan - csak egyszer, az onboarding
     * során állítható be: ha már meg van adva, a UI-on nem is szerkeszthető
     * (lásd profile/edit.blade.php), a validáció pedig emiatt csak addig
     * kéri kötelezően, amíg nincs kitöltve - utána a request-ben esetlegesen
     * érkező gender értéket figyelmen kívül hagyjuk.
     */
    public function update(UpdateProfileRequest $request, ProfileService $profiles): RedirectResponse
    {
        $profiles->update($request->user(), $request->profile(), $request->validated(), session(Profile::SESSION_BIRTHDATE_KEY));

        session()->forget(Profile::SESSION_BIRTHDATE_KEY);

        return redirect()->route('profile.edit')->with('success', __('profile.profile_updated'));
    }

    /**
     * A kép kliens-oldalon (resources/js/avatar-cropper.js) már kör-előnézetben
     * kivágott, fix 480x480-as négyzetté van alakítva - a validáció itt
     * szándékosan tág (a böngésző natívan sok formátumot be tud olvasni egy
     * <canvas>-ba, ami a kliens-oldali vágáshoz kell; a fájlválasztóban
     * ténylegesen kiválasztható típusokat az avatar-manager.blade.php
     * `accept` attribútuma szabja meg). A pixelméret felső határát lásd
     * AvatarService::MAX_INPUT_DIMENSION; a konvertálást és a mentést az
     * AvatarService::storeUpload() végzi.
     */
    public function updateAvatar(UpdateAvatarRequest $request, AvatarService $avatars): JsonResponse
    {
        $validated = $request->validated();

        try {
            $profile = $avatars->storeUpload($request->user(), $validated['avatar']);
        } catch (AvatarUploadFailedException $e) {
            throw $e->toValidationException();
        }

        return response()->json(['avatarUrl' => $profile->avatarUrl()]);
    }

    /**
     * A profilkép (feltöltött fotó vagy illusztrált avatar) eltávolítása - a
     * user utána a kezdőbetűs helyettesítővel jelenik meg.
     */
    public function destroyAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $avatars->remove($request->user());

        return redirect()->route('profile.edit')->with('success', __('profile.avatar_removed'));
    }

    /**
     * A feltöltés alternatívája - egy előre legyártott, illusztrált avatart
     * választ a user (lásd App\Enums\IllustratedAvatar), ha nem szeretne
     * valódi fényképet megosztani.
     */
    public function selectIllustratedAvatar(SelectIllustratedAvatarRequest $request, AvatarService $avatars): JsonResponse
    {
        $validated = $request->validated();

        $profile = $avatars->selectIllustrated($request->user(), IllustratedAvatar::from($validated['key']));

        return response()->json(['avatarUrl' => $profile->avatarUrl()]);
    }
}
