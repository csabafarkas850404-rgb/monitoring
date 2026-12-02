<?php

namespace Tests\Unit;

use App\Models\DynamoLegalAcceptance;
use App\Models\LegalDocument;
use App\Models\LegalRegion;
use App\Models\User;
use App\Repositories\DynamoLegalAcceptanceRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * DynamoLegalAcceptanceRepository::getHistoryForUser() ugyanazt a hibát
 * hordozta, mint az Eloquent testvére (lásd
 * EloquentLegalAcceptanceRepositoryCacheTest docblockja) - a teljes
 * Collection-t cache-elte a document relációval együtt, ami egy valódi
 * (pl. redis) store-on unserialize()-kor __PHP_Incomplete_Class-szá
 * silányulna vissza.
 */
class DynamoLegalAcceptanceRepositoryCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        DynamoLegalAcceptance::all()->each(fn (DynamoLegalAcceptance $acceptance) => $acceptance->delete());

        parent::tearDown();
    }

    public function test_history_is_cached_as_plain_attribute_arrays_and_hydrates_correctly(): void
    {
        $user = User::factory()->create();
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $document = LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 2,
            'is_published' => true,
        ]);

        $repository = new DynamoLegalAcceptanceRepository;
        $repository->logAcceptance([
            'user_id' => $user->id,
            'legal_document_id' => $document->id,
            'type' => 'terms',
            'version' => 2,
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

        $roundTripped = unserialize(serialize($cached), ['allowed_classes' => false]);
        $this->assertIsArray($roundTripped);

        $second = $repository->getHistoryForUser($user->id);

        $this->assertCount(1, $second);
        $acceptance = $second->first();

        $this->assertSame('terms', $acceptance->type);
        $this->assertSame('EU', $acceptance->region_code);
        $this->assertSame(2, $acceptance->document->version);
        $this->assertSame('EU', $acceptance->document->region->code);
    }
}
