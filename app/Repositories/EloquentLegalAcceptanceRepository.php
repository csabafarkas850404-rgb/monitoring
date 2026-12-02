<?php

namespace App\Repositories;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\LegalRegion;
use App\Support\CrossRegionCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class EloquentLegalAcceptanceRepository implements LegalAcceptanceRepository
{
    public function getHistoryForUser(int|string $userId): Collection
    {
        $key = config('legal-compliance.cache_keys.user_acceptance').$userId;

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $this->hydrateAcceptances($cached);
        }

        $acceptances = LegalAcceptance::where('user_id', $userId)
            ->with('document.region')
            ->orderBy('created_at', 'desc')
            ->get();

        Cache::put($key, $this->serializeAcceptances($acceptances), config('legal-compliance.cache_ttls.user_acceptance'));

        return $acceptances;
    }

    /**
     * A cache-be csak a nyers attribútumokat írjuk (nem magát az Eloquent
     * modellt), mert a store (pl. redis) `unserialize()`-ja allowed_classes
     * nélkül fut - egy cache-elt modell-objektum visszaolvasáskor
     * `__PHP_Incomplete_Class`-szá silányulna.
     */
    private function serializeAcceptances(Collection $acceptances): array
    {
        return $acceptances->map(function (LegalAcceptance $acceptance) {
            $document = $acceptance->document;

            return [
                'attributes' => $acceptance->getAttributes(),
                'document' => $document ? [
                    'attributes' => $document->getAttributes(),
                    'region' => $document->region?->getAttributes(),
                ] : null,
            ];
        })->all();
    }

    private function hydrateAcceptances(array $cached): Collection
    {
        return collect($cached)->map(function (array $row) {
            $acceptance = new LegalAcceptance;
            $acceptance->setRawAttributes($row['attributes'], true);
            $acceptance->exists = true;

            if ($row['document']) {
                $document = new LegalDocument;
                $document->setRawAttributes($row['document']['attributes'], true);
                $document->exists = true;

                if ($row['document']['region']) {
                    $region = new LegalRegion;
                    $region->setRawAttributes($row['document']['region'], true);
                    $region->exists = true;
                    $document->setRelation('region', $region);
                }

                $acceptance->setRelation('document', $document);
            }

            return $acceptance;
        });
    }

    public function getAcceptanceForUser(string $type, string $regionCode, int|string $userId): ?LegalAcceptance
    {
        return LegalAcceptance::query()
            ->where('type', $type)
            ->where('region_code', $regionCode)
            ->where('user_id', $userId)
            ->orderBy('id', 'desc')
            ->first();
    }

    public function logAcceptance(array $attributes): void
    {
        LegalAcceptance::create($attributes);

        // getHistoryForUser() 1 órára cache-eli a userhez tartozó előzményt -
        // e nélkül egy most elfogadott dokumentum akár egy órán át hiányozna
        // a "history" nézetből.
        CrossRegionCache::forget(config('legal-compliance.cache_keys.user_acceptance').$attributes['user_id']);
    }
}
