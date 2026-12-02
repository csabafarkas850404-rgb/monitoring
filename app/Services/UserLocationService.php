<?php

namespace App\Services;

use App\Enums\SubscriptionPlan;
use App\Models\User;
use App\Models\UserLocation;
use App\Support\Cities;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A user utolsó ismert GPS-koordinátájának írása/lekérdezése (App\Models\
 * UserLocation, régiónkénti Postgres+PostGIS "locations" kapcsolat) - lásd
 * config/location.php a küszöbértékekhez, App\Http\Controllers\
 * LocationController a beküldő végponthoz, App\Http\Controllers\
 * DiscoverController a 100 km-es szűréshez.
 */
class UserLocationService
{
    /**
     * Frissíti a user koordinátáját, KÉT feltétellel:
     * - ha van már tárolt pont, és annak frissítése óta kevesebb telt el,
     *   mint `config('location.min_update_interval_minutes')`, nem ír;
     * - ha a minimum intervallum már letelt, de a user az előző ponthoz
     *   képest kevesebbet mozdult, mint `config('location.min_update_distance_km')`,
     *   szintén nem ír (csak naponta frissíti az updated_at-et, lásd lent).
     *
     * A döntéshez a legutóbb rögzített pontot a cache-ből olvassuk
     * (lastRecorded()) - a heartbeat-ek túlnyomó többsége (5 percen belül,
     * vagy 1 km-nél kisebb elmozdulás) így Postgres-kapcsolat nélkül fut le;
     * korábban MINDEN heartbeat egy új (TLS-es) Postgres-kapcsolatot és egy
     * SELECT-et jelentett. A távolságot PHP-ban (Haversine) számoljuk.
     *
     * `$explicit`: a user kattintására induló küldés (Discover "Helyzet
     * megosztása" gomb, kapcsoló bekapcsolása). Ilyenkor a cache-t nem
     * hisszük el, hanem a Postgres writerből ellenőrizzük, van-e tényleg
     * sora: ha a cache szerint volt rögzített pont, de a sor azóta eltűnt
     * (pl. az adatbázis újraépítése vagy törlése után), a küszöbök miatt a
     * küldés némán elmaradt volna, a Discover pedig tovább kérte volna a
     * helyzetet - a gomb "nem csinált semmit".
     */
    public function recordLocation(User $user, float $latitude, float $longitude, bool $explicit = false): bool
    {
        $last = $this->lastRecorded($user->id, fresh: $explicit);

        // Kézzel választott helyzetet (setManualLocation()) a GPS nem ír
        // felül, csak frissen tartja, hogy a user ne essen ki a többiek
        // Discoveréből. Ha a csomagja időközben már nem engedi, a GPS-pont
        // azonnal (a lenti küszöbök nélkül) visszaíródik.
        if ($last !== null && $last['manual']) {
            if (SubscriptionPlan::cachedForUser($user)->canChangeLocation()) {
                $this->touchIfStale($user->id, $last);

                return false;
            }

            $last = null;
        }

        if ($last !== null) {
            $lastUpdatedAt = Carbon::createFromTimestamp($last['updated_at']);

            if ($lastUpdatedAt->diffInMinutes(now()) < config('location.min_update_interval_minutes')) {
                return false;
            }

            $movedKm = self::haversineKm($last['latitude'], $last['longitude'], $latitude, $longitude);

            if ($movedKm < config('location.min_update_distance_km')) {
                // A koordináta nem változik, de az updated_at-et ritkán
                // (config('location.freshness_touch_hours')) frissítjük, hogy
                // egy aktív, egy helyben lévő user ne essen ki a Discoverből
                // (lásd nearbyUserIds() elavulási szűrője).
                $this->touchIfStale($user->id, $last);

                return false;
            }
        }

        // Egyetlen INSERT ... ON CONFLICT DO UPDATE: a fenti find() után a
        // korábbi updateOrCreate() ugyanezt a sort még egyszer beolvasta
        // (SELECT + UPDATE/INSERT).
        $now = now();
        UserLocation::upsert(
            [[
                'user_id' => $user->id,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'is_manual' => false,
                'manual_city_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id'],
            ['latitude', 'longitude', 'is_manual', 'manual_city_id', 'updated_at'],
        );
        $this->rememberRecorded($user->id, $latitude, $longitude, $now);

        return true;
    }

    /**
     * Kézzel választott helyzet (csak Platinum, a jogosultságot a hívó
     * ellenőrzi - lásd LocationController::setManual()): a user egy listás
     * város koordinátáján jelenik meg, a saját Discovere és a match-távolság
     * is innen számol, és amíg vissza nem állítja (clearManualLocation()), a
     * GPS-heartbeat nem írja felül (recordLocation()). Egyetlen pozíciót
     * tárolunk, így a többiek is ott látják - mint egy "utazó" mód.
     *
     * @param  array{id: int, latitude: float, longitude: float}  $city  App\Support\Cities::find()
     */
    public function setManualLocation(User $user, array $city): void
    {
        $now = now();
        UserLocation::upsert(
            [[
                'user_id' => $user->id,
                'latitude' => $city['latitude'],
                'longitude' => $city['longitude'],
                'is_manual' => true,
                'manual_city_id' => $city['id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id'],
            ['latitude', 'longitude', 'is_manual', 'manual_city_id', 'updated_at'],
        );
        $this->rememberRecorded($user->id, $city['latitude'], $city['longitude'], $now, $city['id']);
    }

    /**
     * A kézi helyzet beállítása a lista egy városának azonosítójával (a webes
     * LocationController::setManual() és az API közös útja). A jogosultságot
     * (Platinum) a hívó ellenőrzi.
     *
     * @return array{id: int, name: string, country: string, latitude: float, longitude: float}
     *
     * @throws ValidationException ha a város nem szerepel a listán
     */
    public function setManualCity(User $user, int $cityId): array
    {
        $city = Cities::find($cityId);

        if ($city === null) {
            throw ValidationException::withMessages(['city_id' => __('account.manual_location_invalid_city')]);
        }

        $this->setManualLocation($user, $city);

        return $city;
    }

    /**
     * Vissza a valódi (GPS-) helyzethez: a kézi pontot töröljük, a
     * következő heartbeat (resources/js/app.js) azonnal beírja a GPS-pontot.
     * Addig a user nem szerepel a Discoverben - ugyanaz az állapot, mint egy
     * friss belépés után az első heartbeat előtt.
     */
    public function clearManualLocation(User $user): void
    {
        UserLocation::whereKey($user->id)->where('is_manual', true)->delete();
        Cache::forget(self::lastRecordedCacheKey($user->id));
    }

    /**
     * A kézzel választott város GeoNames-azonosítója (App\Support\Cities), ha
     * a user épp kézi helyzetet használ - a beállító felülethez.
     */
    public function manualCityId(User $user): ?int
    {
        $last = $this->lastRecorded($user->id);

        return $last !== null && $last['manual'] ? $last['manual_city_id'] : null;
    }

    /**
     * Ha a pont koordinátája nem változik, az updated_at-et ritkán
     * (config('location.freshness_touch_hours')) frissítjük, hogy egy aktív,
     * egy helyben lévő (vagy kézi helyzetű) user ne essen ki a Discoverből
     * (lásd nearbyUserIds() elavulási szűrője).
     *
     * @param  array{latitude: float, longitude: float, updated_at: int, manual: bool, manual_city_id: int|null}  $last
     */
    private function touchIfStale(int $userId, array $last): void
    {
        if (Carbon::createFromTimestamp($last['updated_at'])->diffInHours(now()) < config('location.freshness_touch_hours')) {
            return;
        }

        $now = now();
        UserLocation::whereKey($userId)->update(['updated_at' => $now]);
        $this->rememberRecorded($userId, $last['latitude'], $last['longitude'], $now, $last['manual_city_id']);
    }

    /**
     * A legutóbb rögzített pont (koordináta + az updated_at időbélyege) -
     * a cache-ből, hiányában a Postgresből (és onnan visszaírva). Null, ha a
     * usernek nincs tárolt pontja (ezt nem cache-eljük: az első heartbeat
     * úgyis rögtön ír).
     *
     * A cache-bejegyzést minden írás (rememberRecorded()) és a törlés
     * (clearLocation()) frissíti - más út nem módosítja a user_locations
     * sort. A lejárat (freshness_touch_hours) védőháló.
     *
     * @return array{latitude: float, longitude: float, updated_at: int, manual: bool, manual_city_id: int|null}|null
     */
    private function lastRecorded(int $userId, bool $fresh = false): ?array
    {
        $cached = $fresh ? null : Cache::get(self::lastRecordedCacheKey($userId));

        // A kézi helyzet bevezetése előtt írt bejegyzésekben nincs "manual"
        // kulcs - azokat újraolvassuk.
        if (is_array($cached) && array_key_exists('manual', $cached)) {
            return $cached;
        }

        $existing = $fresh
            ? UserLocation::query()->useWritePdo()->find($userId)
            : UserLocation::find($userId);

        if (! $existing) {
            Cache::forget(self::lastRecordedCacheKey($userId));

            return null;
        }

        return $this->rememberRecorded(
            $userId,
            $existing->latitude,
            $existing->longitude,
            $existing->updated_at,
            $existing->is_manual ? $existing->manual_city_id : null,
        );
    }

    /**
     * @param  int|null  $manualCityId  a kézzel választott város (null = GPS-pont)
     * @return array{latitude: float, longitude: float, updated_at: int, manual: bool, manual_city_id: int|null}
     */
    private function rememberRecorded(int $userId, float $latitude, float $longitude, CarbonInterface $updatedAt, ?int $manualCityId = null): array
    {
        $recorded = [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'updated_at' => $updatedAt->getTimestamp(),
            'manual' => $manualCityId !== null,
            'manual_city_id' => $manualCityId,
        ];

        Cache::put(self::lastRecordedCacheKey($userId), $recorded, now()->addHours((int) config('location.freshness_touch_hours')));

        return $recorded;
    }

    /**
     * Az N napja nem frissült helyadat törlése - lásd App\Console\Commands\
     * PruneStaleLocationsCommand. A törölt userek "legutóbb rögzített pont"
     * cache-ét is eldobjuk: enélkül a recordLocation() a cache alapján
     * azt hihetné, van tárolt pont, és a küszöbök miatt nem írná újra.
     *
     * @return int a törölt sorok száma
     */
    public function pruneStale(int $retentionDays): int
    {
        $cutoff = now()->subDays($retentionDays);
        $deleted = 0;

        UserLocation::query()
            ->where('updated_at', '<', $cutoff)
            ->select('user_id')
            ->chunkById(1000, function ($locations) use ($cutoff, &$deleted): void {
                $userIds = $locations->pluck('user_id')->all();

                // A feltétel a törlésben is: egy közben frissült sor maradjon.
                $deleted += UserLocation::query()->whereKey($userIds)->where('updated_at', '<', $cutoff)->delete();

                foreach ($userIds as $userId) {
                    Cache::forget(self::lastRecordedCacheKey((int) $userId));
                }
            }, 'user_id');

        return $deleted;
    }

    private static function lastRecordedCacheKey(int $userId): string
    {
        return "user_location:last:{$userId}";
    }

    /**
     * A helyzet-megosztás kikapcsolása - lásd App\Http\Controllers\
     * AccountController::updateLocationSharing(). Ettől kerül ki a user a
     * Discover találatok közül (App\Http\Controllers\DiscoverController
     * csak a tárolt sorral rendelkező usereket adja vissza) - SZÁNDÉKOSAN
     * nem nyeli el a hibát: ez egy user-kezdeményezett, adatvédelmi
     * szempontból releváns művelet, egy sikertelen törlést nem szabad
     * csendben "sikeresként" visszaigazolni a kliens felé.
     *
     * Az "engedélyezve van-e" állapotnak NINCS szerver-oldali párja (lásd
     * resources/js/app.js initLocationHeartbeat() docblockja) - a
     * háttér-heartbeat indítását/a kapcsoló kezdőállapotát böngészőnkénti
     * localStorage-flag dönti el, nem egy DB-lekérdezés minden
     * oldalbetöltésen.
     */
    public function clearLocation(User $user): void
    {
        UserLocation::destroy($user->id);
        Cache::forget(self::lastRecordedCacheKey($user->id));
    }

    /**
     * A user tárolt pozíciójától `$radiusKm`-en belüli, legközelebbi
     * legfeljebb `$limit` user ID-ja (a user nélkül), távolság szerint
     * növekvő sorrendben - vagy null, ha a usernek NINCS tárolt
     * koordinátája (a DiscoverController ilyenkor "location_required"-et
     * ad). PostGIS ST_DWithin + KNN (`<->`) rendezés a `user_locations.geo`
     * generated geography oszlopon, mindkettőt a GiST index gyorsítja.
     *
     * EGYETLEN lekérdezés: a saját pozíció a LATERAL join külső sora (a
     * korábbi külön find() + szomszéd-lekérdezés két Postgres-kör volt). A
     * LEFT JOIN miatt a sor akkor is megjön (null szomszéddal), ha a
     * sugáron belül senki sincs - így a "nincs pozíció" (nincs sor) és a
     * "nincs senki a közelben" (egy null sor) megkülönböztethető.
     *
     * Csak azok a userek szerepelhetnek az eredményben, akiknek VAN tárolt
     * koordinátájuk - ez adja a DiscoverController "koordináta nélküli user
     * senkinek se jelenjen meg" viselkedését, külön szűrés nélkül.
     *
     * A `$limit` azért kell, mert egy sűrű régióban (nagyváros, 100 km-es
     * sugár) a körön belüli userek száma korlátlanul nőhet, és az eredmény
     * a MySQL-oldali `whereIn('id', ...)`-be kerül - lásd
     * config('location.discover_nearby_limit').
     *
     * A `config('location.discover_max_location_age_days')`-nál régebben
     * frissített koordináták kimaradnak (az inaktív userek, illetve egy
     * régióváltás után a régi régió Postgres-ében maradt sorok - lásd
     * /admin/docs/databases 7. pont). Egy aktív, de nem mozgó user sora sem
     * avul el, mert recordLocation() naponta frissíti az updated_at-et.
     *
     * `$minKm` > 0 esetén a `$minKm`-nél közelebbi userek kimaradnak.
     *
     * @return list<int>|null
     */
    public function nearbyUserIds(int $userId, float $radiusKm, int $limit, float $minKm = 0.0): ?array
    {
        $table = (new UserLocation)->getTable();

        // A minimális távolság (a Felfedezés szűrőjéből) a KNN-rendezés
        // mellett szűr: a legközelebbi pontokat átugorja, az index így is a
        // távolság-sorrendet adja, a `$limit` már a gyűrűn belüli találatokra
        // vonatkozik.
        $minDistanceSql = $minKm > 0 ? 'AND NOT ST_DWithin(other.geo, me.geo, ?)' : '';

        $rows = DB::connection('locations')->select(
            <<<SQL
                SELECT nearby.user_id
                FROM {$table} AS me
                LEFT JOIN LATERAL (
                    SELECT other.user_id, other.geo <-> me.geo AS distance
                    FROM {$table} AS other
                    WHERE other.user_id <> me.user_id
                      AND other.updated_at >= ?
                      AND ST_DWithin(other.geo, me.geo, ?)
                      {$minDistanceSql}
                    ORDER BY other.geo <-> me.geo
                    LIMIT ?
                ) AS nearby ON true
                WHERE me.user_id = ?
                ORDER BY nearby.distance
                SQL,
            [
                now()->subDays((int) config('location.discover_max_location_age_days')),
                $radiusKm * 1000,
                ...($minKm > 0 ? [$minKm * 1000] : []),
                $limit,
                $userId,
            ],
        );

        if ($rows === []) {
            return null;
        }

        return array_values(array_map(
            fn (object $row): int => (int) $row->user_id,
            array_filter($rows, fn (object $row): bool => $row->user_id !== null),
        ));
    }

    /**
     * Két koordináta közti gömbi (nagykör-) távolság km-ben - a Föld
     * sugarát 6371 km-nek véve, ugyanazt az elfogadott közelítést használva,
     * mint amit a PostGIS `geography` típus is alkalmaz.
     */
    /**
     * Igaz, ha $otherUserId a $userId Discover-körzetében van: mindkettőnek
     * van tárolt pozíciója, a másik pozíciója elég friss (ugyanaz a
     * discover_max_location_age_days szűrő, mint a nearbyUserIds()-ben), és
     * a kettő legfeljebb $radiusKm-re van egymástól - vagyis $otherUserId
     * megjelenhet $userId Discover-listájában.
     *
     * Egyetlen indexelt PostgreSQL-lekérdezés (a két sor elsődleges kulcson,
     * ST_DWithin a geography oszlopon) - a ritka, jogosultság-jellegű
     * döntésekhez (pl. UserSafetyService::mayReport()), nem a listázáshoz.
     */
    public function isWithinRadius(int $userId, int $otherUserId, float $radiusKm): bool
    {
        $table = (new UserLocation)->getTable();

        $row = DB::connection('locations')->selectOne(
            <<<SQL
                SELECT EXISTS (
                    SELECT 1
                    FROM {$table} AS me
                    JOIN {$table} AS other ON other.user_id = ?
                    WHERE me.user_id = ?
                      AND other.updated_at >= ?
                      AND ST_DWithin(other.geo, me.geo, ?)
                ) AS within_radius
                SQL,
            [
                $otherUserId,
                $userId,
                now()->subDays((int) config('location.discover_max_location_age_days')),
                $radiusKm * 1000,
            ],
        );

        return (bool) $row->within_radius;
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;

        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
