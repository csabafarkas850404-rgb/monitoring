<?php

namespace Tests\Feature;

use App\Models\DynamoUserNotification;
use App\Support\DynamoBatchDelete;
use Aws\DynamoDb\DynamoDbClient;
use Illuminate\Support\Sleep;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * A csomagolást (25 elem/hívás) valódi DynamoDB Local ellen, az
 * UnprocessedItems újraküldést (amit a DynamoDB Local sosem ad vissza) mock
 * klienssel ellenőrizzük.
 */
class DynamoBatchDeleteTest extends TestCase
{
    private const int USER_ID = 987654;

    protected function tearDown(): void
    {
        DynamoUserNotification::where('user_id', self::USER_ID)->get()->each(fn (DynamoUserNotification $n) => $n->delete());

        parent::tearDown();
    }

    public function test_it_deletes_more_items_than_fit_in_one_batch_and_tolerates_duplicate_keys(): void
    {
        foreach (range(1, 30) as $i) {
            DynamoUserNotification::create(['user_id' => self::USER_ID, 'sort_key' => sprintf('%03d', $i), 'type' => 'test']);
        }
        $keys = collect(range(1, 30))->map(fn (int $i) => ['user_id' => self::USER_ID, 'sort_key' => sprintf('%03d', $i)]);

        DynamoBatchDelete::keys(new DynamoUserNotification, $keys->push(['user_id' => self::USER_ID, 'sort_key' => '001']));

        $this->assertCount(0, DynamoUserNotification::where('user_id', self::USER_ID)->get());
    }

    public function test_it_resends_unprocessed_items_with_backoff(): void
    {
        Sleep::fake();
        $prototype = $this->prototypeWithClient($client = Mockery::mock(DynamoDbClient::class));
        $table = $prototype->getTable();
        $second = ['DeleteRequest' => ['Key' => ['user_id' => ['N' => '1'], 'sort_key' => ['S' => 'b']]]];
        $client->shouldReceive('batchWriteItem')->once()->ordered()
            ->with(Mockery::on(fn (array $args) => count($args['RequestItems'][$table]) === 2))
            ->andReturn(['UnprocessedItems' => [$table => [$second]]]);
        $client->shouldReceive('batchWriteItem')->once()->ordered()
            ->with(['RequestItems' => [$table => [$second]]])
            ->andReturn(['UnprocessedItems' => []]);

        DynamoBatchDelete::keys($prototype, [['user_id' => 1, 'sort_key' => 'a'], ['user_id' => 1, 'sort_key' => 'b']]);

        Sleep::assertSequence([Sleep::for(50)->milliseconds()]);
    }

    public function test_it_throws_when_items_stay_unprocessed_after_the_last_attempt(): void
    {
        Sleep::fake();
        $prototype = $this->prototypeWithClient($client = Mockery::mock(DynamoDbClient::class));
        $table = $prototype->getTable();
        $client->shouldReceive('batchWriteItem')->times(5)->andReturnUsing(
            fn (array $args) => ['UnprocessedItems' => [$table => $args['RequestItems'][$table]]],
        );

        $this->expectException(RuntimeException::class);

        DynamoBatchDelete::keys($prototype, [['user_id' => 1, 'sort_key' => 'a']]);
    }

    private function prototypeWithClient(DynamoDbClient $client): DynamoUserNotification
    {
        $prototype = Mockery::mock(DynamoUserNotification::class)->makePartial();
        $prototype->shouldReceive('getClient')->andReturn($client);

        return $prototype;
    }
}
