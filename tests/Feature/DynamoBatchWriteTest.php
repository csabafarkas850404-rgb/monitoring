<?php

namespace Tests\Feature;

use App\Models\DynamoUserNotification;
use App\Support\DynamoBatchWrite;
use Tests\TestCase;

/**
 * Az adagolás és az UnprocessedItems újraküldése a közös send()-ben van -
 * ezt a DynamoBatchDeleteTest ellenőrzi; itt a PutRequest-ek (valódi
 * DynamoDB Local ellen).
 */
class DynamoBatchWriteTest extends TestCase
{
    private const int USER_ID = 987655;

    protected function tearDown(): void
    {
        DynamoUserNotification::where('user_id', self::USER_ID)->get()->each(fn (DynamoUserNotification $n) => $n->delete());

        parent::tearDown();
    }

    public function test_it_writes_more_models_than_fit_in_one_batch_with_all_their_attributes(): void
    {
        $models = collect(range(1, 30))->map(fn (int $i) => new DynamoUserNotification([
            'user_id' => self::USER_ID,
            'sort_key' => sprintf('%03d', $i),
            'type' => 'test',
            'url' => null,
        ]));

        DynamoBatchWrite::putModels($models);

        $stored = DynamoUserNotification::where('user_id', self::USER_ID)->get();
        $this->assertCount(30, $stored);
        $this->assertSame('test', $stored->first()->type);
    }
}
