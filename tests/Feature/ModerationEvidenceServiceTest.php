<?php

namespace Tests\Feature;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\ModerationEvidenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * ModerationEvidenceService::snapshotConversation() a REPORTER saját
 * (frozen) home_region_code-jából kell olvasson - lásd App\Models\
 * DynamoUserMatch/DynamoMessage docblockja és /admin/docs/chat 1.5 pont. Enélkül
 * cross-region matchnél a jelentő saját üzeneteit sose találná meg a
 * bizonyíték-mentés (a régi, globális connection-en olvasva üres eredményt
 * kapna).
 */
class ModerationEvidenceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    /**
     * A reporter (EU-home) éppen a US deploymentből van kiszolgálva (pl.
     * utazás miatt - lásd App\Models\UserRegion, ami FÜGGETLEN a
     * default_region_code-tól) - ez a legfontosabb eset, amit ez a fix
     * javít: a régi (onRegion() NÉLKÜLI) kód ilyenkor a HELYI (US) connection-t
     * nézte volna, ahol a reporter üzenete sosincs, üres bizonyítékot adva.
     */
    public function test_it_reads_the_reporters_own_conversation_even_when_served_by_the_other_deployment(): void
    {
        Bus::fake();

        // A jelentést épp a US deployment szolgálja ki, de a reporter home
        // régiója EU - a "region_eu" kapcsolatot a teszt-suite tényleges
        // DynamoDB-local endpointjára mutatjuk, hogy a reporter saját (EU)
        // másolatának write+read útvonala ténylegesen végigfusson - lásd
        // ChatServiceMessageRegionRoutingTest hasonló trükkje.
        Config::set('dynamodb.connections.region_eu', config('dynamodb.connections.'.config('dynamodb.default')));
        Config::set('region-guard.region', 'US');

        $reporter = User::factory()->create(['default_region_code' => 'EU']);
        $reported = User::factory()->create(['default_region_code' => 'EU']);

        app(MatchesService::class)->createMatch($reporter->id, $reported->id);
        app(ChatService::class)->sendMessage($reporter->id, $reported->id, 'Szia!');

        $snapshot = app(ModerationEvidenceService::class)->snapshotConversation($reporter->id, $reported->id);

        $this->assertCount(1, $snapshot);
        $this->assertSame('Szia!', $snapshot[0]['body']);
    }
}
