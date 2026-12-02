<?php

namespace App\Services;

use App\Enums\IllustratedAvatar;
use App\Exceptions\AvatarUploadFailedException;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * A profilkép kezelése: feltöltött fotó (WEBP-re konvertálva a
 * Profile::AVATAR_DISK-re), egy előre legyártott illusztrált avatar
 * választása (lásd App\Enums\IllustratedAvatar), vagy a kép eltávolítása. A
 * kettő kizárja egymást (lásd Profile::avatarUrl()), és csere után a régi
 * feltöltött fájl a tárhelyről is törlődik.
 */
class AvatarService
{
    /**
     * A mentett avatar oldalhossza (px) - megegyezik a kliens vágó
     * kimenetével (resources/js/avatar-cropper.js OUTPUT_SIZE). A listákban
     * ennél nagyobb sosem jelenik meg, így egy módosított kliens se
     * tölthet fel teljes felbontású fotót a CDN-forgalom terhére.
     */
    public const int SIZE = 480;

    /**
     * A feltöltött kép legnagyobb elfogadott oldalhossza (px) - a validáció
     * (ProfileController::updateAvatar()) a dekódolás ELŐTT, a fájl
     * fejlécéből ellenőrzi: a GD a teljes képet kitömöríti a memóriába
     * (pixelenként 4 bájt), így egy kis fájlméretű, de óriási felbontású PNG
     * ("decompression bomb") a memory_limit-et túllépve fatális hibával
     * állította volna le a kérést.
     */
    public const int MAX_INPUT_DIMENSION = 2048;

    /**
     * @throws AvatarUploadFailedException ha a kép nem dekódolható, vagy nem menthető
     */
    public function storeUpload(User $user, UploadedFile $file): Profile
    {
        try {
            $encoded = (string) ImageManager::usingDriver(GdDriver::class)
                ->decodeBinary(file_get_contents($file->getRealPath()))
                ->scaleDown(self::SIZE, self::SIZE)
                ->encode(new WebpEncoder(quality: 85));
        } catch (Throwable $e) {
            throw new AvatarUploadFailedException('A kép nem dolgozható fel.', previous: $e);
        }

        $profile = $user->profile()->firstOrNew();

        // Tartalom-hash-es útvonal: ugyanaz a kép mindig ugyanazt az utat
        // kapja, ezért a "nincs valódi változás" ellenőrzéshez (az űrlapok
        // csak tényleges változáskor mentenek) elég az utat összevetni -
        // korábban ehhez a régi képet az S3-ból le kellett tölteni (exists +
        // get, két hívás minden feltöltésnél). Egy adott úton a tartalom
        // sosem változik, ezért a böngésző és a CDN (booker-infra
        // cloudfront.tf) egy évig, újraellenőrzés nélkül cache-elheti.
        $path = 'avatars/'.$user->id.'-'.substr(hash('sha256', $encoded), 0, 16).'.webp';

        if ($profile->avatar_path === $path) {
            return $profile;
        }

        $oldPath = $profile->avatar_path;

        if (! Storage::disk(Profile::AVATAR_DISK)->put($path, $encoded, [
            'visibility' => 'public',
            'ContentType' => 'image/webp',
            'CacheControl' => 'public, max-age=31536000, immutable',
        ])) {
            throw new AvatarUploadFailedException('A kép nem menthető a tárhelyre.');
        }

        $profile->user_id = $user->id;
        $profile->avatar_path = $path;
        $profile->illustrated_avatar_key = null;
        $profile->save();

        // Csak a sikeres mentés után: egy elbukó save() mellett a profil
        // különben egy már törölt fájlra mutatna.
        $this->deleteFile($oldPath);

        return $profile;
    }

    /**
     * Az illusztrált avatarok mindenki számára közös, statikus SVG-k (lásd
     * IllustratedAvatar::assetUrl()) - nem másoljuk le őket felhasználónként,
     * csak a kiválasztott kulcsot mentjük.
     */
    public function selectIllustrated(User $user, IllustratedAvatar $avatar): Profile
    {
        $profile = $user->profile()->firstOrNew();

        if ($profile->illustrated_avatar_key === $avatar) {
            return $profile;
        }

        // A régi fájl törlése csak a sikeres mentés után: egy elhasaló mentésnél a profil
        // továbbra is a régi fájlra mutat.
        $oldPath = $profile->avatar_path;

        $profile->user_id = $user->id;
        $profile->avatar_path = null;
        $profile->illustrated_avatar_key = $avatar;
        $profile->save();

        $this->deleteFile($oldPath);

        return $profile;
    }

    /**
     * A profilkép (feltöltött fotó vagy illusztrált avatar) eltávolítása - a
     * user utána a kezdőbetűs helyettesítővel jelenik meg.
     */
    public function remove(User $user): void
    {
        $profile = $user->profile;

        if (! $profile || (! $profile->avatar_path && ! $profile->illustrated_avatar_key)) {
            return;
        }

        $oldPath = $profile->avatar_path;

        $profile->avatar_path = null;
        $profile->illustrated_avatar_key = null;
        $profile->save();

        $this->deleteFile($oldPath);
    }

    /**
     * A régi avatar-fájl törlése csere/váltás után. Egy meghiúsult törlés
     * csak egy árva fájlt hagy a tárhelyen, ami nem indokolja az egyébként
     * sikeres mentés elbukását - ezért csak jelezzük.
     */
    private function deleteFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        try {
            Storage::disk(Profile::AVATAR_DISK)->delete($path);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
