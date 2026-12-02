<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Konténerenkénti (web-taszkonkénti) gyorsítótár a ritkán változó, de MINDEN
 * bejelentkezett kérésen olvasott globális kulcsokhoz - jelenleg a jogi
 * megfelelőség két kulcsa (LegalCountry::getRegionsForCountries(),
 * LegalDocument::getLatestVersions()). Ezek a "cache" store-ból (Redis)
 * kérésenként 2 olvasást jelentettek, ami a kérésenkénti Redis-forgalom kb.
 * harmada; így taszkonként legfeljebb config('cache.local_ttl_seconds')-onként
 * egy olvasás marad. A Redis-réteg mögötte megmarad (onnan tölt).
 *
 * Az érvénytelenítés (forget()) csak a SAJÁT konténerben hat azonnal - a
 * többi web-taszk legfeljebb a TTL leteltéig a régi értéket látja. A jogi
 * dokumentumok publikálásánál és az ország-régió térkép módosításánál ez a
 * néhány másodperc elfogadható; gyakran változó vagy userenkénti adatot ide
 * NE tegyél.
 *
 * A "local" store élesben a konténer fájlrendszere (config/cache.php), a
 * tesztekben array.
 */
final class NodeLocalCache
{
    public const string STORE = 'local';

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::memo(self::STORE)->remember($key, (int) config('cache.local_ttl_seconds'), $callback);
    }

    public static function forget(string $key): void
    {
        Cache::memo(self::STORE)->forget($key);
    }
}
