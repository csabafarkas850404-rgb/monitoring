<?php

namespace App\Models;

use App\Enums\BillingCustomerType;
use App\Enums\CompanySize;
use App\Enums\ProfileUseCase;
use App\Models\Concerns\CachedByUserId;
use App\Traits\HasQueuedAudits;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * A user "ki vagy" adatai (fióktípus, cégadatok, felhasználási cél, saját időzóna) és a profilképe -
 * külön modell, hogy a User ne tartalmazzon opcionális, regisztráció UTÁN kitöltendő adatokat.
 *
 * Az account_type a BillingCustomerType enumot használja (individual/company), így a /billing oldal
 * számlázási adatainak előtöltése (típus, név/cégnév) közvetlenül a profilból történhet. A számlázási
 * adatok maguk a BillingAccount-ban maradnak.
 *
 * @property BillingCustomerType|null $account_type
 * @property CompanySize|null $company_size
 * @property ProfileUseCase|null $use_case
 */
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use CachedByUserId, HasFactory, HasQueuedAudits;

    /**
     * 1:1 a userrel: a user_id az elsődleges kulcs (nincs külön id oszlop) -
     * az audit-naplók auditálható azonosítója is a user_id.
     */
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'user_id',
        'account_type',
        'company_name',
        'website',
        'company_size',
        'job_title',
        'use_case',
        'timezone',
        'avatar_path',
    ];

    protected function casts(): array
    {
        return [
            'account_type' => BillingCustomerType::class,
            'company_size' => CompanySize::class,
            'use_case' => ProfileUseCase::class,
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
     * oldalbetöltésen így enélkül
     * egy külön SQL-lekérdezés futna a "profiles" táblán szinte minden
     * kérésnél. Ugyanaz a minta, mint App\Models\UserRegion::cached()-nél:
     * setRawAttributes()-szal hidratáljuk, sosem cache-elt Eloquent-példányt
     * tárolunk (lásd App\Models\User::findCached() docblockja, miért).
     *
     * FONTOS: a visszaadott példányon - a UserRegion::cached()-hez és
     * User::findCached()-hez hasonlóan - SOSE hívj save()-et: kizárólag
     * OLVASÁSRA használd.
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
}
