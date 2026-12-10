<?php

namespace App\Models;

use App\Models\Concerns\CachedByUserId;
use App\Traits\HasQueuedAudits;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * A user demográfiai/megjelenítési adatai (születési dátuma, profilképe) -
 * külön modell, hogy a User ne tartalmazzon opcionális, regisztráció UTÁN
 * kitöltendő adatokat.
 *
 * A születési dátum a social és a telefonos regisztrációkor azonnal ide kerül
 * (lásd a CreatesRegisteredUser trait); a jelszavas (e-mailes) regisztráció
 * után az onboarding lépésén (lásd App\Http\Controllers\OnboardingController).
 * A SESSION_BIRTHDATE_KEY a korábbi (profil-oldalon véglegesített) folyamat
 * maradványa: a még nyitott, régi session-ök miatt a
 * App\Http\Controllers\ProfileController::update() továbbra is kezeli.
 */
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use CachedByUserId, HasFactory, HasQueuedAudits;

    /**
     * A régi folyamatban a profil-oldal mentésekor ide-mentendő születési
     * dátum session-kulcsa (a regisztráció már közvetlenül ír, lásd fent).
     */
    public const string SESSION_BIRTHDATE_KEY = 'pending_profile_birthdate';

    /**
     * 1:1 a userrel: a user_id az elsődleges kulcs (nincs külön id oszlop) -
     * az audit-naplók auditálható azonosítója is a user_id.
     */
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'user_id',
        'birthdate',
        'avatar_path',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A profil nyers attribútumokkal cache-elt lekérdezése user_id alapján -
     * a navbar-avatar olvassa minden bejelentkezett
     * oldalbetöltésen (és az API-kapu az isComplete() ellenőrzéshez), így enélkül
     * egy külön SQL-lekérdezés futna a "profiles" táblán szinte minden
     * kérésnél. Ugyanaz a minta, mint App\Models\UserRegion::cached()-nél:
     * setRawAttributes()-szal hidratáljuk, sosem cache-elt Eloquent-példányt
     * tárolunk (lásd App\Models\User::findCached() docblockja, miért).
     *
     * FONTOS: a visszaadott példányon - a UserRegion::cached()-hez és
     * User::findCached()-hez hasonlóan - SOSE hívj save()-et: kizárólag
     * OLVASÁSRA (pl. isComplete() ellenőrzés) használd.
     *
     * A "nincs profil" eredményt is cache-eljük (false): egy még profilt nem
     * töltött user (lásd a docblockot fent - a sor csak az első mentéskor jön
     * létre) különben minden kérésénél SQL-lekérdezést futtatna. A profil
     * létrejöttekor a saved() hook eldobja.
     */
    public static function cachedByUserId(int $userId): ?self
    {
        return self::cachedMany([$userId])->get($userId);
    }

    protected static function userCachePrefix(): string
    {
        return 'profile:';
    }

    protected static function userCacheTtl(): int
    {
        return (int) config('profile.cache_ttl');
    }

    /**
     * A ténylegesen feltöltött profilfotók tárhelye - lásd
     * config/filesystems.php "s3_avatars" diszkje (publikus visibility, a
     * böngészőnek közvetlenül el kell érnie). ProfileController és
     * AccountDeletionService is ezt a konstanst használja, hogy a
     * disk-választás egyetlen helyen legyen karbantartva.
     */
    public const string AVATAR_DISK = 's3_avatars';

    /**
     * A feltöltött profilkép URL-je (null, ha nincs).
     *
     * Minden feltöltés EGYEDI fájlnevet kap (avatars/{user_id}-{random}.{ext}),
     * így minden csere garantáltan másik URL-t ad vissza - cache-busting
     * query paraméter emiatt nem szükséges, egy konkrét fájlnév tartalma
     * sosem változik meg utólag.
     *
     * SZÁNDÉKOSAN NINCS $disk->exists() ellenőrzés a URL visszaadása előtt -
     * ez korábban (amíg az avatar_path a helyi "public" diszken élt) szinte
     * ingyenes volt (egyszerű file_exists()), de az s3_avatars diszkre
     * állás óta ez egy VALÓDI, hálózati HTTP-hívás lenne az S3-nak, minden
     * egyes avatarUrl()-hívásnál - listákban (userenként egyszer) ez
     * másodperceket jelentene (szekvenciális S3-hívások). Az avatar_path -> létező fájl
     * invariánst a ProfileController (feltöltéskor/cserekor mindig együtt
     * frissíti a fájlt és az oszlopot) és az AccountDeletionService
     * (törléskor mindkettőt együtt üríti) már úgyis garantálja - nincs
     * indok ezt minden olvasásnál újra, hálózati hívással leellenőrizni.
     */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return Storage::disk(self::AVATAR_DISK)->url($this->avatar_path);
    }

    /**
     * Az onboarding kész: a születési dátum meg van adva (a becenév a users
     * táblában él, de ugyanazon az űrlapon kérjük - lásd
     * App\Http\Controllers\OnboardingController).
     */
    public function hasPersonalDetails(): bool
    {
        return $this->birthdate !== null;
    }

    /**
     * Van-e feltöltött profilkép (opcionális, lásd isComplete()).
     */
    public function hasAvatar(): bool
    {
        return $this->avatar_path !== null;
    }

    /**
     * A profil "kitöltöttnek" számít, ha az onboarding kész (személyes
     * adatok) - ezt csak a mobil API kapuja (AccessGate::ProfileIncomplete) kéri
     * számon, a webes felület nem. A profilkép opcionális.
     */
    public function isComplete(): bool
    {
        return $this->hasPersonalDetails();
    }
}
