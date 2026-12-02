<?php

namespace Tests\Unit;

use App\Models\LegalDocument;
use App\Models\LegalRegion;
use App\Models\User;
use App\Repositories\EloquentLegalAcceptanceRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * EloquentLegalAcceptanceRepository::getHistoryForUser() korábban a teljes
 * Eloquent Collection-t (document.region eager loaddal együtt) cache-elte -
 * ez egy valódi (pl. redis) store-on unserialize()-kor allowed_classes nélkül
 * __PHP_Incomplete_Class-szá silányulna vissza. Ez a teszt azt ellenőrzi,
 * hogy a cache-be kizárólag nyers attribútum-tömbök kerülnek, és hogy
 * azokból a modellek (a document/region relációval együtt) hitelesen
 * visszaépíthetők.
 */
class EloquentLegalAcceptanceRepositoryCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_cached_as_plain_attribute_arrays_and_hydrates_correctly(): void
    {
        $user = User::factory()->create();
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $document = LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 3,
            'is_published' => true,
        ]);

        $repository = new EloquentLegalAcceptanceRepository;
        $repository->logAcceptance([
            'user_id' => $user->id,
            'legal_document_id' => $document->id,
            'type' => 'terms',
            'version' => 3,
            'region_code' => 'EU',
            'country_code' => 'HU',
            'locale' => 'hu',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
        ]);

        $first = $repository->getHistoryForUser($user->id);
        $this->assertCount(1, $first);

        $cacheKey = config('legal-compliance.cache_keys.user_acceptance').$user->id;
        $cached = Cache::get($cacheKey);

        $this->assertIsArray($cached);
        $this->assertIsArray($cached[0]['attributes']);
        $this->assertIsArray($cached[0]['document']['attributes']);

        // Ez szimulálja, amit egy redis/database cache store belsőleg csinál -
        // ha itt egy objektum menne át, __PHP_Incomplete_Class jönne vissza.
        $roundTripped = unserialize(serialize($cached), ['allowed_classes' => false]);
        $this->assertIsArray($roundTripped);

        $second = $repository->getHistoryForUser($user->id);

        $this->assertCount(1, $second);
        $acceptance = $second->first();

        $this->assertSame('terms', $acceptance->type);
        $this->assertSame('EU', $acceptance->region_code);
        $this->assertSame(3, $acceptance->document->version);
        $this->assertSame('EU', $acceptance->document->region->code);
    }
}
