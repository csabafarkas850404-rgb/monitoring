<?php

namespace App\Http\Controllers;

use App\Exceptions\AvatarUploadFailedException;
use App\Http\Requests\UpdateAvatarRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\AvatarService;
use App\Services\ProfileService;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * A /profile önálló oldal a profil (név, fióktípus, cégadatok, felhasználási cél, időzóna,
     * profilkép) kezelésére, elkülönítve a fiókbeállításoktól (/account).
     */
    public function edit(): View
    {
        return view('profile.edit', [
            'profile' => auth()->user()->profile,
            'timezones' => DateTimeZone::listIdentifiers(),
            'defaultTimezone' => (string) config('monitoring.timezone'),
        ]);
    }

    /**
     * A profil mentése (lásd ProfileService::update()).
     */
    public function update(UpdateProfileRequest $request, ProfileService $profiles): RedirectResponse
    {
        $profiles->update($request->user(), $request->profile(), $request->validated());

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
     * A profilkép eltávolítása - a user utána a kezdőbetűs helyettesítővel
     * jelenik meg.
     */
    public function destroyAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $avatars->remove($request->user());

        return redirect()->route('profile.edit')->with('success', __('profile.avatar_removed'));
    }
}
