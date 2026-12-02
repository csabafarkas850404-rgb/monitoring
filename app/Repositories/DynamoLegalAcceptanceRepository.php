<?php

namespace App\Repositories;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\DynamoLegalAcceptance;
use App\Models\LegalDocument;
use App\Models\LegalRegion;
use App\Support\CrossRegionCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DynamoLegalAcceptanceRepository implements LegalAcceptanceRepository
{
    public function getHistoryForUser(int|string $userId): Collection
    {
        $key = config('legal-compliance.cache_keys.user_acceptance').$userId;

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $this->hydrateAcceptances($cached);
        }

        // Egyetlen indexelt Query a user_id hash key-en (nem Scan), a range key (ULID)
        // miatt a DynamoDB natívan időrendben adja vissza a találatokat.
        $acceptances = DynamoLegalAcceptance::query()
            ->where('user_id', $userId)
            ->decorate(function ($raw) {
                $raw->query['ScanIndexForward'] = false;
            })
            ->get();

        $acceptances = $this->attachDocuments($acceptances);

        Cache::put($key, $this->serializeAcceptances($acceptances), config('legal-compliance.cache_ttls.user_acceptance'));

        return $acceptances;
    }

    public function getAcceptanceForUser(string $type, string $regionCode, int|string $userId): ?DynamoLegalAcceptance
    {
        // A base tábla user_id hash key-én indexelt Query (nem Scan), a range key (ULID) miatt
        // ScanIndexForward=false-szal a legújabb elöl. A type és a region_code szűrő-
        // kifejezésként fut, a DynamoDB viszont a Limitet a szűrés ELŐTT alkalmazza, ezért
        // nem használunk limit(1)-et: a get() az összes oldalt végigolvassa (LastEvaluatedKey),
        // és a legelső találat a legújabb. Egy user sorainak száma kicsi (dokumentumtípusonként
        // és régiónként verziónként egy elfogadás), így ez jellemzően egyetlen lap.
        return DynamoLegalAcceptance::query()
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where('region_code', $regionCode)
            ->decorate(function ($raw) {
                $raw->query['ScanIndexForward'] = false;
            })
            ->get()
            ->first();
    }

    public function logAcceptance(array $attributes): void
    {
        DynamoLegalAcceptance::create($attributes);

        // getHistoryForUser() 1 órára cache-eli a userhez tartozó előzményt -
        // e nélkül egy most elfogadott dokumentum akár egy órán át hiányozna
        // a "history" nézetből.
        CrossRegionCache::forget(config('legal-compliance.cache_keys.user_acceptance').$attributes['user_id']);
    }

    /**
     * A dokumentumok MySQL-ben élnek, a DynamoDB oldal nem tud natív join-t/eager
     * loadingot csinálni, ezért ezt egy darab batch lekérdezéssel pótoljuk: a Dynamo
     * Query-ből kigyűjtött legal_document_id-kra egyetlen whereIn() query.
     */
    private function attachDocuments(Collection $acceptances): Collection
    {
        $documentIds = $acceptances->pluck('legal_document_id')->filter()->unique()->values();

        $documents = LegalDocument::with('region')
            ->whereIn('id', $documentIds)
            ->get()
            ->keyBy('id');

        return $acceptances->each(function (DynamoLegalAcceptance $acceptance) use ($documents) {
            $acceptance->setRelation('document', $documents->get($acceptance->legal_document_id));
        });
    }

    /**
     * A cache-be csak a nyers attribútumokat írjuk (nem magát a modellt),
     * mert a store (pl. redis) `unserialize()`-ja allowed_classes nélkül fut -
     * egy cache-elt modell-objektum visszaolvasáskor `__PHP_Incomplete_Class`-
     * szá silányulna.
     */
    private function serializeAcceptances(Collection $acceptances): array
    {
        return $acceptances->map(function (DynamoLegalAcceptance $acceptance) {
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
            $acceptance = new DynamoLegalAcceptance;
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
}
