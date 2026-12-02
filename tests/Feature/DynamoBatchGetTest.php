<?php

namespace Tests\Feature;

use App\Models\DynamoUserNotification;
use App\Support\DynamoBatchGet;
use App\Support\DynamoBatchWrite;
use Tests\TestCase;

/**
 * BatchGetItem hívásonként legfeljebb 100 kulcsot fogad - a DynamoBatchGet
 * adagol (valódi DynamoDB Local ellen).
 */
class DynamoBatchGetTest extends TestCase
{
    private const int USER_ID = 987656;

    protected function tearDown(): void
    {
        DynamoUserNotification::where('user_id', self::USER_ID)->get()->each(fn (DynamoUserNotification $n) => $n->delete());

        parent::tearDown();
    }

    public function test_it_reads_more_keys_than_fit_in_one_batch_and_skips_missing_ones(): void
    {
        DynamoBatchWrite::putModels(collect(range(1, 130))->map(fn (int $i) => new DynamoUserNotification([
            'user_id' => self::USER_ID,
            'sort_key' => sprintf('%03d', $i),
            'type' => 'test',
        ])));
        $keys = collect(range(1, 131))->map(fn (int $i) => ['user_id' => self::USER_ID, 'sort_key' => sprintf('%03d', $i)]);

        $models = DynamoBatchGet::models(new DynamoUserNotification, $keys);

        $this->assertCount(130, $models);
        $this->assertSame('test', $models->first()->type);
        $this->assertNotContains('131', $models->pluck('sort_key'));
    }
}
