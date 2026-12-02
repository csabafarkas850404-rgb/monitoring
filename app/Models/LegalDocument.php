<?php

namespace App\Models;

use App\Support\CrossRegionCache;
use App\Support\NodeLocalCache;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;

class LegalDocument extends Model
{
    use HasQueuedAudits;

    protected $fillable = ['type', 'legal_region_id', 'version', 'is_published'];

    /**
     * Típusonként és régiónként (az ország nélküli típusoknál régió nélkül)
     * a legfrissebb PUBLIKÁLT dokumentum: a legnagyobb verziószámú, azonos
     * verziónál a később felvitt (nagyobb id). Ugyanez a szabály dönt a
     * checkpointon (getLatestVersions()) és a publikus listán
     * (showComplianceDocuments()) - korábban az előbbi a legnagyobb id-t, az
     * utóbbi a legnagyobb verziót vette, így egy később publikált, kisebb
     * verziószámú dokumentumnál a kettő mást mutatott. A verziószám a
     * döntő, mert az elfogadás is verziót hasonlít (LegalComplianceService::
     * isLegalDocumentNeedAcceptance()), és új tervezet csak a legutóbb
     * publikáltnál nagyobb verzióval vihető fel (StoreDocumentRequest).
     */
    public function scopeLatestPublished(Builder $query): Builder
    {
        return $query->where('legal_documents.is_published', true)
            ->whereNotExists(function (QueryBuilder $newer): void {
                $newer->selectRaw('1')
                    ->from('legal_documents as newer')
                    ->where('newer.is_published', true)
                    ->whereColumn('newer.type', 'legal_documents.type')
                    ->where(fn (QueryBuilder $sameRegion) => $sameRegion
                        ->whereColumn('newer.legal_region_id', 'legal_documents.legal_region_id')
                        ->orWhere(fn (QueryBuilder $bothGlobal) => $bothGlobal->whereNull('newer.legal_region_id')->whereNull('legal_documents.legal_region_id')))
                    ->where(fn (QueryBuilder $isNewer) => $isNewer
                        ->whereColumn('newer.version', '>', 'legal_documents.version')
                        ->orWhere(fn (QueryBuilder $sameVersion) => $sameVersion->whereColumn('newer.version', 'legal_documents.version')->whereColumn('newer.id', '>', 'legal_documents.id')));
            });
    }

    /**
     * A típus (és régió) legutóbb publikált verziószáma - az új tervezet
     * ennél nagyobb kell legyen (StoreDocumentRequest).
     */
    public static function latestPublishedVersion(string $type, ?int $legalRegionId): ?int
    {
        $version = static::query()
            ->where('type', $type)
            ->where('legal_region_id', $legalRegionId)
            ->where('is_published', true)
            ->max('version');

        return $version === null ? null : (int) $version;
    }

    /**
     * A getLatestVersions() által (Redis + konténerenkénti helyi réteg) cache-elt
     * adatok érvénytelenítése -
     * publishDocument() hívja, miután egy dokumentumot publikált. Enélkül a
     * frissen publikált (pl. kötelező elfogadást igénylő) dokumentum
     * verziója akár egy órán át (cache_ttls.published_document_version) nem
     * jelenne meg sem a EnsureLegalCompliance middleware, sem a
     * PublicComplianceController::checkpoint() számára, tehát a userek nem
     * kapnának elfogadási felszólítást az új verzióra.
     *
     * A konténerenkénti helyi réteget (App\Support\NodeLocalCache) csak ebben
     * a konténerben tudjuk eldobni, a többi web-taszk legfeljebb
     * config('cache.local_ttl_seconds') múlva látja az új verziót.
     *
     * A getLatestVersions() kulcsa opcionálisan országkód szerint is
     * variál (lásd ott), ezért minden ismert országkódra külön-külön is
     * felejtjük a kulcsot - cache tag helyett, mert a 'database' cache
     * store (lásd .env.example CACHE_STORE) nem támogat tag-eket.
     */
    public static function flushLatestVersionsCache(): void
    {
        $key = config('legal-compliance.cache_keys.published_document_version');

        $keys = [$key];
        NodeLocalCache::forget($key);

        foreach (LegalCountry::getCountryCodes() as $countryCode) {
            $countryKey = $key.':'.strtoupper($countryCode);

            $keys[] = $countryKey;
            NodeLocalCache::forget($countryKey);
        }

        // A többi régió Redisében is (egyetlen DEL), lásd App\Support\CrossRegionCache.
        CrossRegionCache::forget($keys);
    }

    /**
     * Minden dokumentumtípusból (és régióból) a legfrissebb publikált verzió
     * (lásd scopeLatestPublished()); ha $countryCode meg van adva, az ottani
     * url-jével együtt - ilyenkor az a dokumentum, aminek nincs sora az adott
     * országra, kimarad (nem egy régebbi verzió lép a helyére).
     */
    public static function getLatestVersions(?string $countryCode = null): array
    {
        // Az országkód a cache-kulcs része: egységesen nagybetűs, hogy a kulcs
        // pontosan azonos legyen azzal, amit a flushLatestVersionsCache() töröl.
        // A hívó (LegalComplianceService::getPublishedDocuments()) csak ismert
        // országkódot ad át - tetszőleges kódra itt nem keletkezhet kulcs.
        $countryCode = $countryCode ? strtoupper($countryCode) : null;
        $key = config('legal-compliance.cache_keys.published_document_version').($countryCode ? ':'.$countryCode : '');

        // A Redis-réteg elé egy konténerenkénti helyi réteg (lásd
        // App\Support\NodeLocalCache): ez a kulcs minden bejelentkezett
        // kérésen olvasódik.
        return NodeLocalCache::remember($key, fn () => Cache::memo()->remember(
            $key,
            config('legal-compliance.cache_ttls.published_document_version'),
            function () use ($countryCode) {
                $query = self::query()
                    ->latestPublished()
                    ->select([
                        'legal_documents.id',
                        'legal_documents.type',
                        'legal_documents.legal_region_id',
                        'legal_documents.version as max_version',
                        'legal_regions.code as region_code',
                    ])
                    ->leftJoin('legal_regions', 'legal_documents.legal_region_id', '=', 'legal_regions.id');

                // Ha van országkód, behúzzuk az ahhoz tartozó URL-t is
                if ($countryCode) {
                    $query->addSelect('legal_document_countries.url')
                        ->join('legal_document_countries', 'legal_documents.id', '=', 'legal_document_countries.legal_document_id')
                        ->join('legal_countries', 'legal_document_countries.legal_country_id', '=', 'legal_countries.id')
                        ->where('legal_countries.code', $countryCode);
                }

                return $query->get()->toArray();
            }));
    }

    public static function showComplianceDocuments(string $type): array
    {
        if (! in_array($type, config('legal-compliance.document_types'))) {
            abort(404);
        }

        $key = config('legal-compliance.cache_keys.published_document').':'.$type;

        return Cache::remember(
            $key,
            config('legal-compliance.cache_ttls.published_document'),
            function () use ($type) {
                $latestDocuments = LegalDocument::with([
                    'countries.country',
                    'region',
                ])
                    ->where('type', $type)
                    ->latestPublished()
                    ->get();

                return $latestDocuments->flatMap(function ($document) {
                    return $document->countries->map(function ($docCountry) use ($document) {
                        // Konvertáljuk tömbbé, hogy ne az Eloquent objektumot mutáljuk közvetlenül
                        $countryArray = $docCountry->toArray();
                        $countryArray['region_name'] = $document->region ? $document->region->name : null;

                        return $countryArray;
                    });
                })
                    ->filter(fn ($item) => ! empty($item['url']))
                    ->groupBy('region_name')
                    ->toArray(); // <--- A végén tiszta tömbbé alakítjuk
            }
        );
    }

    /**
     * @return BelongsTo<LegalRegion, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(LegalRegion::class, 'legal_region_id');
    }

    /**
     * @return HasMany<LegalDocumentCountry, $this>
     */
    public function countries(): HasMany
    {
        return $this->hasMany(LegalDocumentCountry::class);
    }
}
