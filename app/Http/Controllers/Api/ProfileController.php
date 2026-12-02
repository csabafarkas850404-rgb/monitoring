<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AvatarUploadFailedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiUpdateProfileRequest;
use App\Http\Requests\UpdateAvatarRequest;
use App\Http\Resources\ProfileResource;
use App\Models\Profile;
use App\Services\AvatarService;
use App\Services\ProfileService;
use Illuminate\Http\Request;

/**
 * A saját profil a mobil API-n (a webes ProfileController megfelelője): olvasás,
 * becenév / születési dátum módosítása, profilkép feltöltése és a kép törlése. A mentés logikája közös a weben
 * (App\Services\ProfileService, App\Services\AvatarService).
 *
 * A profil-végpontok az onboardingot is szolgálják (mint a weben), ezért a
 * profil-kapu nélküliek.
 */
class ProfileController extends Controller
{
    /**
     * Olvasás: a profil a cache-ből jön (Profile::cachedByUserId() - a kapuk
     * ugyanezt a bejegyzést olvassák, a user-providerrel egy Redis-körben), így
     * külön SQL-lekérdezés nincs. A cache-elt példány csak olvasásra való.
     */
    public function show(Request $request): ProfileResource
    {
        $user = $request->user();
        $user->setRelation('profile', Profile::cachedByUserId($user->id));

        return new ProfileResource($user);
    }

    public function update(ApiUpdateProfileRequest $request, ProfileService $profiles): ProfileResource
    {
        $user = $request->user();

        $profiles->update($user, $request->profile(), $request->validated());

        return new ProfileResource($user->load('profile'));
    }

    /**
     * A feltöltött kép tetszőleges méretű lehet (az AvatarService 480 px-es
     * WEBP-re alakítja), a pixelméret felső határát a UpdateAvatarRequest szabja
     * meg. Multipart kérés, 'avatar' fájlmezővel.
     */
    public function updateAvatar(UpdateAvatarRequest $request, AvatarService $avatars): ProfileResource
    {
        $user = $request->user();

        try {
            $avatars->storeUpload($user, $request->validated('avatar'));
        } catch (AvatarUploadFailedException $e) {
            throw $e->toValidationException();
        }

        return new ProfileResource($user->load('profile'));
    }

    /**
     * Idempotens: a profilkép nélküli user hívása is 200, a változatlan profillal.
     */
    public function destroyAvatar(Request $request, AvatarService $avatars): ProfileResource
    {
        $user = $request->user();

        $avatars->remove($user);

        return new ProfileResource($user->load('profile'));
    }
}
