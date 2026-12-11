<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use App\Services\LocalizedPriceService;
use App\Support\BatchedCachePut;
use App\Support\CrossRegionCache;
use App\Support\DynamoBatchDelete;
use App\Support\LoginMethods;
use App\Support\PhoneNumber;
use App\Traits\HasQueuedAudits;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Laravel\Cashier\Billable;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\TaxId;

// role SZÁNDÉKOSAN nincs a lenti listában - lásd App\Http\Middleware\
// EnsureUserIsAdmin / EnsureUserHasAdminPermission. Csak közvetlen
// ->role = ...; ->save() hívással (pl. AdminUserController::updateRole(),
// php artisan admin:set-role) állítható, sosem tömeges kitöltéssel
// (request adatból), hogy egy privilege-escalation ne csússzon be egy
// ProfileController::update()-szerű mass-assignment hívásba.
#[Fillable(['name', 'email', 'pending_email', 'email_verified_at', 'password', 'locale', 'default_region_code', 'default_country_code', 'temp_region_code', 'accepted_compliance', 'monthly_report_enabled'])]
#[Hidden(['password', 'remember_token', 'mfa_totp_secret', 'phone', 'phone_hash'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use Billable {
        subscriptions as cashierSubscriptions;
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasQueuedAudits, Notifiable, SoftDeletes;

    /**
     * A user megjelenítési időzónája: a profilban megadott, egyébként a rendszer alapértelmezése
     * (config('monitoring.timezone')). A profil a cache-ből jön (Profile::cachedByUserId()), nincs külön lekérdezés.
     */
    public function displayTimezone(): string
    {
        return Profile::cachedByUserId($this->id)->timezone ?? (string) config('monitoring.timezone');
    }

    /**
     * Az adatbázis-oszlop default(0)-ja csak az INSERT-kor alkalmazott,
     * DB-oldali értéket adja - egy frissen példányosított (még nem
     * mentett/frissen létrehozott) User modellen a role attribútum e
     * nélkül hiányzó marad (nem 0), ami a Role enum cast-nak NULL-t adna
     * át, és pl. $user->role->canAccessAdminPermission(...) hívása fatal
     * hibával állna el. Ez a property biztosítja, hogy memóriában is
     * mindig legyen egy induló érték, összhangban a DB default-tal.
     */
    protected $attributes = [
        'role' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'accepted_compliance' => 'array',
            'monthly_report_enabled' => 'boolean',
            'role' => Role::class,
            'mfa_totp_secret' => 'encrypted',
            'mfa_totp_confirmed_at' => 'datetime',
            'phone' => 'encrypted',
            'phone_verified_at' => 'datetime',
            'sessions_invalidated_at' => 'datetime',
        ];
    }

    /**
     * SMS-es belépésnél - a szám titkosítva tárolódik, ezért a keresés a
     * HMAC hash-én fut (lásd App\Support\PhoneNumber::hash()).
     */
    public static function findByPhone(string $phoneNumber): ?self
    {
        return static::where('phone_hash', PhoneNumber::hash($phoneNumber))->first();
    }

    /**
     * SMS-kóddal igazolt telefonszám beállítása (null: eltávolítás). Nem
     * menti a modellt.
     */
    public function setVerifiedPhone(?string $phoneNumber): void
    {
        $this->forceFill([
            'phone' => $phoneNumber,
            'phone_hash' => $phoneNumber === null ? null : PhoneNumber::hash($phoneNumber),
            'phone_verified_at' => $phoneNumber === null ? null : now(),
        ]);
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /**
     * Marad-e belépési mód, ha a megadott Google/Facebook-kötést, illetve a
     * telefonszámot eltávolítjuk: jelszó, másik social fiók, telefonszám
     * bekapcsolt SMS-belépéssel, vagy megerősített címmel a belépő link. Az
     * utolsó belépési mód nem távolítható el (lásd AccountController::
     * destroySocialAccount(), AccountPhoneController::destroy()), különben a
     * user kizárná magát - aktiválatlan vagy elírt címnél véglegesen.
     */
    public function hasSignInMethodBesides(?SocialAccount $socialAccount = null, bool $phone = false): bool
    {
        return $this->password !== null
            || $this->socialAccounts()->when($socialAccount, fn (Builder $query) => $query->whereKeyNot($socialAccount->id))->exists()
            || (! $phone && $this->phone_hash !== null && LoginMethods::isEnabled('sms'))
            || ($this->hasVerifiedEmail() && LoginMethods::isEnabled('email_link'));
    }

    /**
     * @return HasMany<UserReportAppeal, $this>
     */
    public function appeals(): HasMany
    {
        return $this->hasMany(UserReportAppeal::class);
    }

    /**
     * @return HasMany<SupportTicket, $this>
     */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    /**
     * A "Saját hibabejelentéseim" oldal jegyei: a user saját jegyei, és -
     * ha az e-mail-címe megerősített - a vendégként, ugyanerről a címről
     * beküldött jegyek is. Megerősítetlen címnél a vendég-jegyek NEM
     * jelennek meg, mert a vendég jegyénél a megadott cím nincs ellenőrizve:
     * bárki beírhatná más címét, és a szövege megjelenne annál a usernél.
     *
     * @return Builder<SupportTicket>
     */
    public function visibleSupportTickets(): Builder
    {
        return SupportTicket::query()->where(function (Builder $query): void {
            $query->where('user_id', $this->id);

            if ($this->hasVerifiedEmail()) {
                // Nincs mellette "user_id IS NULL": guest_email csak user nélküli
                // jegyen van (lásd SupportTicketService::submit()), a két sima
                // egyenlőség VAGY-át pedig a MySQL a két index uniójával oldja
                // fel - a null-feltétellel a user_id index összes vendég-jegyét
                // végigolvasta. A cím kisbetűsítve tárolódik (SupportTicket::guestEmail()).
                $query->orWhere('guest_email', mb_strtolower($this->email));
            }
        });
    }

    /**
     * @return HasMany<UserAbuseSignal, $this>
     */
    public function abuseSignals(): HasMany
    {
        return $this->hasMany(UserAbuseSignal::class);
    }

    /**
     * @return HasOne<BillingAccount, $this>
     */
    public function billingAccount(): HasOne
    {
        return $this->hasOne(BillingAccount::class);
    }

    /**
     * A Cashier relációja chaperone()-nal: a betöltött előfizetések "owner"
     * relációja ez a user lesz, nem egy újabb users lekérdezés (pl. a
     * Stripe-hívásokhoz, lásd Subscription::items()).
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->cashierSubscriptions()->chaperone('owner');
    }

    /**
     * Felülírja a Laravel\Cashier\Billable::preferredCurrency() alapból
     * fix config('cashier.currency')-t visszaadó implementációját - a
     * Cashier ezt olvassa ki egyszeri Stripe Checkout Charge (lásd
     * PaymentController::checkoutOneTime() -> checkoutCharge()) tényleges
     * pénzneméhez, tehát ez dönti el, MILYEN PÉNZNEMBEN terheli meg
     * ténylegesen a Stripe a usert - lásd LocalizedPriceService::
     * currencyForUser() docblockja a pontos (számlázási cím > földrajzi
     * helyzet) prioritásról.
     */
    public function preferredCurrency(): string
    {
        return strtolower(app(LocalizedPriceService::class)->currencyForUser($this));
    }

    /**
     * Felülírja a Laravel\Cashier\Billable::stripeAddress() üres
     * alapértelmezését: a Stripe Customer címe a számlázási cím
     * (BillingAccount::billing_address), ugyanaz, ami a számlára is kerül.
     * A Stripe Tax ez alapján adóz (a Checkout nem kér külön címet, lásd
     * PaymentController::taxCheckoutOptions()) - korábban a Checkout saját
     * címet kért, ami eltérhetett a számla címétől. A Cashier az ügyfél
     * létrehozásakor (createAsStripeCustomer()) magától átadja.
     *
     * @return array{line1?: string, postal_code?: string, city?: string, country?: string, state?: string}
     */
    public function stripeAddress(): array
    {
        $address = $this->billingAccount?->billing_address;

        if ($address === null) {
            return [];
        }

        return array_filter([
            'line1' => $address->addressLine,
            'postal_code' => $address->postCode,
            'city' => $address->city,
            'country' => $address->countryCode,
            'state' => $address->state,
        ], fn (?string $value): bool => filled($value));
    }

    /**
     * A számlázási cím átvitele egy már létező Stripe Customerre - a Stripe
     * Tax a megújító számlákat is a Customer címe alapján adózza. Ügyfél
     * nélkül nincs teendő: az első checkout a címmel hozza létre.
     *
     * @throws ApiErrorException
     */
    public function syncStripeAddress(): void
    {
        if (! $this->hasStripeId() || ($address = $this->stripeAddress()) === []) {
            return;
        }

        $this->updateStripeCustomer(['address' => $address]);
    }

    /**
     * A céges vevő adóazonosítójának átvitele a Stripe Customerre (tax ID): a Stripe Tax ez alapján alkalmaz
     * fordított adózást az EU-s adóalany vevőre. A régi, eltérő tax ID-kat törli, magánszemélynél mindet.
     * Ügyfél nélkül nincs teendő. Az adóazonosítót a Stripe elutasíthatja (érvénytelen érték): ilyenkor
     * naplózzuk, és a Stripe a megszokott módon adóz tovább (a számla a ténylegesen beszedett kulcsot követi,
     * lásd VatRateResolver::resolve()).
     *
     * @throws ApiErrorException
     */
    public function syncStripeTaxId(): void
    {
        if (! $this->hasStripeId()) {
            return;
        }

        $desired = $this->billingAccount?->stripeTaxIdPayload();
        $present = false;

        foreach ($this->taxIds() as $taxId) {
            /** @var TaxId $taxId */
            if ($desired !== null && $taxId->type === $desired['type'] && $taxId->value === $desired['value']) {
                $present = true;

                continue;
            }

            $this->deleteTaxId($taxId->id);
        }

        if ($desired === null || $present) {
            return;
        }

        try {
            $this->createTaxId($desired['type'], $desired['value']);
        } catch (InvalidRequestException $e) {
            Log::warning('A Stripe elutasította a céges adóazonosítót.', ['user_id' => $this->id, 'type' => $desired['type'], 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Admin keresőmezőkhöz: email vagy numerikus ID alapján - lásd
     * AdminAuditLogController/AdminRefundController, korábban mindkettő
     * saját, egymással byte-for-byte azonos private metódust tartott fenn
     * ugyanerre.
     *
     * $withTrashed: a törölt (anonimizált, soft-delete-elt) fiókot is megtalálja -
     * az e-mail-címe ilyenkor már az anonimizált cím, ezért gyakorlatilag ID
     * alapján. A visszatérítés oldal használja: egy törölt fiók függő elállását
     * is rendezni kell (lásd AdminRefundController::index()).
     */
    public static function findByEmailOrId(string $query, bool $withTrashed = false): ?self
    {
        return static::query()
            ->when($withTrashed, fn ($q) => $q->withTrashed())
            ->where(fn ($q) => $q->where('email', $query)
                ->when(is_numeric($query), fn ($q) => $q->orWhere('id', (int) $query)))
            ->first();
    }

    /**
     * Az admin "Felhasználók" keresője (App\Http\Controllers\Admin\AdminUserController),
     * ahol egy admin gyakran csak egy e-mail-részletre emlékszik. Sorrend: szám esetén pontos
     * e-mail vagy ID; egyébként pontos e-mail-egyezés (a művelet utáni visszairányítás e-maillel
     * keres, és ugyanarra a fiókra kell érkeznie); végül e-mail-részlet (LIKE %query%), e-mail
     * szerint rendezve, legfeljebb $limit találat. Több találatnál a hívó listát mutat, és az
     * admin választja ki a fiókot - korábban az első, rendezés nélküli (tehát tetszőleges)
     * találat kapott törlés/átjelentkezés gombot.
     *
     * A részlet-keresés az e-mail-indexet végigolvassa (a vezető % miatt nem tud tartományt
     * használni), de a rendezés + limit miatt $limit találat után megáll.
     *
     * A findByEmailOrId()-t használó PÉNZÜGYI/audit műveletek (visszatérítés, tranzakció-
     * elemzés, audit napló) SZÁNDÉKOSAN pontos egyezéssel keresnek.
     *
     * @return Collection<int, self>
     */
    public static function searchByEmailOrId(string $query, int $limit): Collection
    {
        if (is_numeric($query)) {
            return static::where('email', $query)
                ->orWhere('id', (int) $query)
                ->limit($limit)
                ->get()
                ->toBase();
        }

        $exact = static::where('email', $query)->get()->toBase();

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        // A LIKE-ban speciális jelentésű karaktereket (%, _) escape-eljük,
        // hogy egy olyan email, ami ténylegesen tartalmaz aláhúzást
        // (gyakori, pl. "john_doe@..."), ne illeszkedjen "bármilyen egy
        // karakter" helyettesítőként véletlenül más emailekre is.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

        return static::where('email', 'like', '%'.$escaped.'%')
            ->orderBy('email')
            ->limit($limit)
            ->get()
            ->toBase();
    }

    /**
     * Egy user lekérése ID alapján az auth rendszer ÁLTAL MÁR HASZNÁLT
     * cache-bejegyzésből (lásd App\Support\PrefetchingUserProvider::
     * retrieveById(), ami PONTOSAN ugyanezt csinálja a bejelentkezett user
     * session-beli feloldásához). Ez a helper
     * ugyanazt a cache-bejegyzést teszi elérhetővé BÁRMELYIK más kódrészlet
     * számára (nem csak az auth rendszernek) - ha egy user már cache-elve
     * van (mert pl. be van jelentkezve), egy másik, TETSZŐLEGES helyről jövő
     * lekérdezése sem generál DB-hívást.
     *
     * A cache-bejegyzés a fenti booted() saved()/deleted() hookjain keresztül
     * automatikusan érvénytelenítődik BÁRMILYEN attribútum-változásnál (ez a
     * meglévő mechanizmus, nem itt vezetjük be) - fontos ugyanakkor, hogy
     * csak olyan írás számít "változásnak", ami tényleges Eloquent modell-
     * eseményt vált ki (pl. egy $model->save()/update()); egy nyers query
     * builder ->update() hívás (pl. User::whereKey($id)->update([...])) NEM
     * fut át a booted() hookon, tehát az ILYEN írásoknak a hívó oldalon kell
     * gondoskodniuk az invalidálásról (vagy - ahogy ez az app teszi - inkább
     * modell-példányon keresztül frissíteni, lásd UserSafetyService).
     *
     * FONTOS: a visszaadott példányon SOSE hívj save()-et/update()-et - a
     * cache-ből hidratált modell "original" állapota a cache pillanatnyi
     * (akár egy hajszálnyit elavult) tartalmát tükrözi, egy erre épülő
     * mentés visszaírhatna elavult mezőket. Kizárólag OLVASÁSRA
     * (megjelenítés, email-címzett, notification routing stb.) használd -
     * biztonsági/jogosultsági döntéshez (role, suspended_at,
     * restricted_at ellenőrzése) se használd, azokhoz mindig friss
     * lekérdezés kell.
     *
     * Egy kérésen belül ugyanaz a bejegyzés csak egyszer jön Redisből: a
     * session guard ('web') már feloldott userét (ugyanebből a cache-ből
     * vagy DB-ből töltötte) adjuk vissza, más usernél pedig a Cache::memo()
     * tartja meg az első olvasást. A 'jwt' guard userét csak akkor, ha az
     * már a teljes user (az api.gates middleware után); a csak a token
     * claimjeiből épített, hiányos attribútumú usert nem (lásd
     * JwtService::userFromClaims()).
     */
    public static function findCached(int $id): ?self
    {
        $webGuard = Auth::guard('web');

        if ($webGuard->hasUser() && $webGuard->id() === $id) {
            return clone $webGuard->user();
        }

        // Az API-n az EnsureApiAccessGates a claimekből épített usert a
        // teljes (ugyanebből a cache-ből vagy DB-ből töltött) userre cseréli.
        // A teljes modellt a 'password' attribútum megléte különbözteti meg a
        // csak claimeket hordozótól.
        $jwtGuard = Auth::guard('jwt');

        if ($jwtGuard->hasUser() && (int) $jwtGuard->id() === $id && array_key_exists('password', $jwtGuard->user()->getAttributes())) {
            return clone $jwtGuard->user();
        }

        $prefix = config('cache-auth-user.key_prefix', 'auth_user:');
        $store = config('cache-auth-user.store');
        $cacheKey = $prefix.$id;

        $cached = Cache::memo($store)->get($cacheKey);

        if (is_array($cached)) {
            $user = new static;
            $user->setRawAttributes($cached, true);
            $user->exists = true;

            return $user;
        }

        $user = static::find($id);

        if ($user) {
            $ttl = config('cache-auth-user.ttl', 86400);
            Cache::memo($store)->put($cacheKey, $user->getAttributes(), $ttl);
        }

        return $user;
    }

    /**
     * Laravel Notification/Mail rendszer automatikusan ezt használja (lásd
     * Illuminate\Notifications\NotificationSender / Illuminate\Mail\Mailable
     * ::withLocale()) - ennek köszönhetően a notification/mailable osztályok
     * NEM hívnak kézzel app()->setLocale()-t (ami a User korábbi,
     * HasLocalePreference nélküli állapotában a teljes, folyamat-szintű
     * locale-t is elmozdította volna, mert a Localizable trait csak akkor
     * állítja vissza az eredeti locale-t, ha VAN preferredLocale() - lásd
     * vendor/laravel/framework/src/Illuminate/Support/Traits/Localizable.php).
     */
    public function preferredLocale(): ?string
    {
        return $this->locale ?: null;
    }

    public function sendEmailVerificationNotification(): void
    {
        $url = URL::temporarySignedRoute(
            'verification.verify', // A route neve
            Carbon::now()->addMinutes(config('auth.verification.expire', 60)), // Lejárati idő (alapértelmezetten 60 perc)
            [
                'id' => $this->getKey(),
                'hash' => sha1($this->getEmailForVerification()),
            ]
        );
        $this->notify(new VerifyEmailQueued($url));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordQueued($token));
    }

    /**
     * Az audit napló (HasQueuedAudits) ezeknek a mezőknek a változását nem
     * rögzíti: a remember_token a belépés/kilépés mechanikája ("emlékezz
     * rám"), maga az esemény a belépés/kilépés auditjában már szerepel (lásd
     * App\Listeners\Concerns\DispatchesAuthAudit). Egy csak a tokent
     * cserélő mentés így nem indít külön audit-jobot.
     *
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        // phone_verified_at: minden SMS-es belépés frissíti (lásd
        // PhoneLoginStepUpService) - a szám cseréje a phone/phone_hash
        // változásaként továbbra is naplózódik.
        return ['remember_token', 'phone_verified_at'];
    }

    protected static function booted(): void
    {
        // A név- és a felfüggesztés-cache-t a memón át olvassuk (lásd
        // suspendedAmong(), nameCacheKey()), ezért a
        // törlésük is azon megy, különben a kérés további része a memóból a
        // régi értéket látná.
        static::saved(function ($user) {
            self::forgetCachesAroundCommit($user);
        });

        static::deleted(function ($user) {
            self::forgetCachesAroundCommit($user);

            // Az fcm_tokens DynamoDB táblán nincs (nem is lehet) SQL foreign key
            // cascade - ez pótolja azt, amit a MySQL-es verzió automatikusan
            // elintézett volna.
            DynamoBatchDelete::models(
                DynamoFcmToken::where('user_id', $user->id)
                    ->withIndex('user_id-index')
                    ->get()
            );
        });
    }

    /**
     * Azonnal töröl, és tranzakción belül a commit UTÁN is: a mentés és a
     * commit között egy párhuzamos kérés újra beírhatná a régi sort a
     * (24 órás) auth-user cache-be, amit aztán semmi nem érvénytelenítene.
     */
    private static function forgetCachesAroundCommit(self $user): void
    {
        self::forgetCachesInAllRegions($user);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => self::forgetCachesInAllRegions($user));
        }
    }

    /**
     * Az auth-user, név és felfüggesztés cache törlése a saját és a többi
     * régió Redisében is (lásd App\Support\CrossRegionCache) - egy
     * felfüggesztés/módosítás a másik régióban sem maradhat a TTL-ig élő.
     */
    private static function forgetCachesInAllRegions(self $user): void
    {
        $authUserKey = config('cache-auth-user.key_prefix').$user->id;
        $keys = [self::nameCacheKey($user->id), self::suspendedCacheKey($user->id)];

        // Az auth-user külön store-ra is mehet (lásd config/cache-auth-user.php);
        // az alapértelmezettnél egyetlen távoli DEL elég mindhárom kulcsra.
        if (config('cache-auth-user.store') === null) {
            CrossRegionCache::forget([$authUserKey, ...$keys]);

            return;
        }

        CrossRegionCache::forget($keys);
        CrossRegionCache::forget($authUserKey, config('cache-auth-user.store'));
    }

    /**
     * A user nevének cache-kulcsa.
     * Hosszú (NAME_CACHE_TTL_SECONDS) TTL-lel biztonságosan cache-elhető,
     * mert a fenti booted() saved()/deleted() hookjai minden mezőváltozásra
     * (így az AccountController-en át történő névmódosításra is) törlik.
     */
    public static function nameCacheKey(int $id): string
    {
        return 'user_name_cache:'.$id;
    }

    public const int NAME_CACHE_TTL_SECONDS = 86400;

    /**
     * A user felfüggesztett állapotának cache-kulcsa - lásd suspendedAmong().
     * Ugyanúgy a booted() saved()/deleted() hookjai törlik, mint a név-cache-t.
     */
    public static function suspendedCacheKey(int $id): string
    {
        return 'user_suspended_cache:'.$id;
    }

    public const int SUSPENDED_CACHE_TTL_SECONDS = 3600;

    /**
     * A megadott userek közül a felfüggesztettek id-ja. A felfüggesztett user
     * a többiek számára láthatatlan (matchek, chat), és nekik sem lehet
     * üzenni - ezt a chat minden kérésénél ellenőrizni kell, ezért a döntés
     * userenként cache-elt jelzőből jön (csoportos olvasás, hiányzókra egyetlen
     * lekérdezés), nem minden alkalommal DB-ből. A jelző a mentéskor törlődik
     * (lásd booted()), ezért a felfüggesztés/feloldás azonnal érvényesül - de
     * csak modell-példányon keresztüli mentésnél (lásd findCached() docblockja).
     * A memón át olvas, így egy előre, csoportosan betöltött kulcs nem jár újabb Redis-körrel.
     *
     * @param  Collection<int, int>  $userIds
     * @return Collection<int, int>
     */
    public static function suspendedAmong(Collection $userIds): Collection
    {
        $userIds = $userIds->map(fn (int|string $id) => (int) $id)->unique()->values();

        if ($userIds->isEmpty()) {
            return collect();
        }

        $cacheKeys = $userIds->mapWithKeys(fn (int $id) => [$id => self::suspendedCacheKey($id)]);
        $cached = Cache::memo()->many($cacheKeys->values()->all());

        $suspended = $userIds->filter(fn (int $id) => ($cached[$cacheKeys[$id]] ?? null) !== null && (int) $cached[$cacheKeys[$id]] === 1);
        $missingIds = $userIds->filter(fn (int $id) => ($cached[$cacheKeys[$id]] ?? null) === null);

        if ($missingIds->isNotEmpty()) {
            $suspendedMissing = static::whereIn('id', $missingIds)->whereNotNull('suspended_at')->pluck('id')->map(fn ($id) => (int) $id);

            // Hiányzó (pl. törölt) userre is 0 kerül - nem felfüggesztett.
            BatchedCachePut::many(
                $missingIds->mapWithKeys(fn (int $id) => [self::suspendedCacheKey($id) => $suspendedMissing->contains($id) ? 1 : 0])->all(),
                self::SUSPENDED_CACHE_TTL_SECONDS,
            );

            $suspended = $suspended->merge($suspendedMissing);
        }

        return $suspended->values();
    }
}
