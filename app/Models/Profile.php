<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Enums\LookingFor;
use App\Models\Concerns\CachedByUserId;
use App\Traits\HasQueuedAudits;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * A user demográfiai/megjelenítési adatai (neme, születési dátuma,
 * profilképe) - korábban a users tábla oszlopai voltak (birthdate,
 * avatar_path), külön modellbe kerültek, hogy a User ne tartalmazzon
 * opcionális, regisztráció UTÁN kitöltendő adatokat.
 *
 * A nem és a születési dátum a social és a telefonos regisztrációkor azonnal
 * ide kerül (lásd a CreatesRegisteredUser trait); a jelszavas (e-mailes)
 * regisztráció után az onboarding első lépésén (lásd
 * App\Http\Controllers\OnboardingController). A SESSION_BIRTHDATE_KEY a korábbi (profil-oldalon véglegesített)
 * folyamat maradványa: a még nyitott, régi session-ök miatt a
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
        'gender',
        'looking_for',
        'discover_age_min',
        'discover_age_max',
        'discover_distance_min_km',
        'discover_distance_max_km',
        'birthdate',
        'avatar_path',
        'illustrated_avatar_key',
    ];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'looking_for' => LookingFor::class,
            'birthdate' => 'date',
            'illustrated_avatar_key' => IllustratedAvatar::class,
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
     * App\Http\Middleware\EnsureProfileIsComplete ezt hívja minden
     * bejelentkezett oldalbetöltésen (isComplete() ellenőrzéshez), így enélkül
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
     * Az illusztrált (előre legyártott) avatarok a public/images/avatars/
     * alatt statikus, MINDENKI számára közös SVG-ként léteznek - ha a user
     * ilyet választott, nincs mit a diszken keresni, egyszerűen ennek a
     * közös fájlnak az URL-jét adjuk vissza (lásd IllustratedAvatar::
     * assetUrl()). Csak akkor nézzük a ténylegesen feltöltött (avatar_path)
     * fájlt, ha NINCS kiválasztott illusztrált avatar - a kettő kölcsönösen
     * kizárja egymást, lásd AvatarService::storeUpload()/
     * selectIllustrated().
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
     * egyes avatarUrl()-hívásnál - a DiscoverController::list()-ben (ahol ez
     * userenként egyszer fut le egy candidate-listán) ez volt az oka, hogy
     * 100 usernél is 10+ másodpercig tartott a lekérdezés (szekvenciális
     * S3-hívások, lásd git blame/PR). Az avatar_path -> létező fájl
     * invariánst a ProfileController (feltöltéskor/cserekor mindig együtt
     * frissíti a fájlt és az oszlopot) és az AccountDeletionService
     * (törléskor mindkettőt együtt üríti) már úgyis garantálja - nincs
     * indok ezt minden olvasásnál újra, hálózati hívással leellenőrizni.
     */
    public function avatarUrl(): ?string
    {
        if ($this->illustrated_avatar_key) {
            return $this->illustrated_avatar_key->assetUrl();
        }

        if (! $this->avatar_path) {
            return null;
        }

        return Storage::disk(self::AVATAR_DISK)->url($this->avatar_path);
    }

    /**
     * Az onboarding első lépése kész: a nem és a születési dátum meg van
     * adva (a becenév a users táblában él, de ugyanazon az űrlapon kérjük -
     * lásd App\Http\Controllers\OnboardingController).
     */
    public function hasPersonalDetails(): bool
    {
        return $this->gender !== null && $this->birthdate !== null;
    }

    /**
     * Az onboarding második lépése kész: a user feltöltött képet vagy
     * illusztrált avatart választott (a kettő kölcsönösen kizárja egymást,
     * lásd avatarUrl()).
     */
    public function hasAvatar(): bool
    {
        return $this->avatar_path !== null || $this->illustrated_avatar_key !== null;
    }

    /**
     * A profil "kitöltöttnek" számít, ha az onboarding mindkét lépése kész:
     * megvannak a személyes adatok ÉS a profilkép (kötelező), lásd
     * EnsureProfileIsComplete.
     */
    public function isComplete(): bool
    {
        return $this->hasPersonalDetails() && $this->hasAvatar();
    }

    /** A Felfedezés kor-szűrőjének alsó és felső határa (év). */
    public const int FILTER_AGE_MIN = 18;

    public const int FILTER_AGE_MAX = 99;

    /**
     * A Felfedezés szűrője a szűrő-űrlap számára, alapértékekkel kitöltve (a
     * NULL oszlop "nincs korlát"-ot jelent). `set`: a user már elmentett
     * szűrőt - a "kit keresel" (looking_for) csak a szűrő mentésekor kap
     * értéket, így ennek hiánya jelzi, hogy a Felfedezés szűrője még
     * beállítatlan, és azt kell elsőként megmutatni.
     *
     * @return array{set: bool, looking_for: ?string, age_min: int, age_max: int, distance_min: int, distance_max: int}
     */
    public function discoverFilter(): array
    {
        return [
            'set' => $this->looking_for !== null,
            'looking_for' => $this->looking_for?->value,
            'age_min' => $this->discover_age_min ?? self::FILTER_AGE_MIN,
            'age_max' => $this->discover_age_max ?? self::FILTER_AGE_MAX,
            'distance_min' => $this->discover_distance_min_km ?? 0,
            'distance_max' => min($this->discover_distance_max_km ?? PHP_INT_MAX, self::filterDistanceMax()),
        ];
    }

    /** A távolság-szűrő felső határa (km): a Felfedezés globális sugara. */
    public static function filterDistanceMax(): int
    {
        return (int) config('location.discover_radius_km');
    }
}
