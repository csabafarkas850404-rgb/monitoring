<?php

namespace App\Models;

use App\Support\CrossRegionCache;
use App\Support\NodeLocalCache;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * @property int|null $document_countries_count withCount('documentCountries') töltheti fel
 */
class LegalCountry extends Model
{
    use HasQueuedAudits;

    protected $fillable = ['legal_region_id', 'name', 'code', 'default_locale'];

    public static function getCountryCodes(): array
    {
        return array_keys(self::getRegionsForCountries());
    }

    /**
     * Cache::memo(): egy kérésen (vagy queue jobon) belül csak az első
     * hívás olvas Redisből - pl. a refund a joghatóság régiójához és a
     * RefundPolicyResolver is kéri. A korábbi process-szintű statikus
     * tároló helyett, ami egy queue workerben jobokon át is megmaradt (az
     * admin módosítása után is a régi listát adta), és üres listát nem
     * tartott meg. Az admin a memón át törli (lásd AdminComplianceController).
     *
     * @return array<string, string|null> országkód => régiókód
     */
    public static function getRegionsForCountries(): array
    {
        $key = config('legal-compliance.cache_keys.regions_for_countries');

        return NodeLocalCache::remember($key, fn () => Cache::memo()->remember($key, config('legal-compliance.cache_ttls.regions_for_countries'), function () {
            return self::with('region')
                ->get()
                ->pluck('region.code', 'code')
                ->toArray();
        }));
    }

    /**
     * Az ország-régió térkép eldobása a Redis-cache-ből és ennek a
     * konténernek a helyi cache-éből, és a többi régió Redisében is (lásd
     * App\Support\CrossRegionCache) - a többi web-taszk a helyi TTL-en
     * (config('cache.local_ttl_seconds')) belül látja (lásd App\Support\NodeLocalCache).
     */
    public static function forgetRegionsForCountries(): void
    {
        $key = config('legal-compliance.cache_keys.regions_for_countries');

        CrossRegionCache::forget($key);
        NodeLocalCache::forget($key);
    }

    /**
     * @return BelongsTo<LegalRegion, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(LegalRegion::class, 'legal_region_id');
    }

    /**
     * A legal_document_countries.legal_country_id FK-ja NEM cascade (lásd
     * 2026_06_11_000001_create_compliance_base_tables.php) - egy már
     * dokumentumverzióhoz kötött ország törlése ezért DB szinten úgyis
     * elutasítódna; ezt a relációt a törlés előtti ellenőrzéshez (lásd
     * AdminComplianceController::destroyCountry()) használjuk, hogy ne nyers
     * QueryException-t kapjon az admin.
     *
     * @return HasMany<LegalDocumentCountry, $this>
     */
    public function documentCountries(): HasMany
    {
        return $this->hasMany(LegalDocumentCountry::class, 'legal_country_id');
    }
}
