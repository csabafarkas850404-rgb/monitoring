<?php

namespace App\Support;

use Aws\DynamoDb\DynamoDbClient;
use Generator;

/**
 * Közös lapozó a nyers AWS SDK Scan/Query hívásokhoz (ExclusiveStartKey /
 * LastEvaluatedKey ciklus) - korábban ez a do/while blokk szó szerint
 * megismételve élt DailyDigestService::countLogins(), TransactionAnalyticsService::
 * scanAll() és MatchesService::countMatchesCreatedBetween() metódusaiban
 * (mindhárom `scan`-t hívott közvetlenül) - most, hogy ezek Query-re álltak
 * át a day_bucket GSI-n keresztül (lásd App\Support\DynamoDayBuckets), a
 * lapozás mindkét hívástípusra (`scan`/`query`) egyaránt ugyanígy működik,
 * ezért egy helyen él.
 *
 * Generator, hogy egy nagy találati halmaz ne épüljön fel egyszerre a
 * memóriában, mielőtt a hívó elkezdené feldolgozni.
 */
class DynamoDbPaginator
{
    /**
     * @param  'scan'|'query'  $operation
     * @return Generator<int, array> nyers (marshalled, AWS-formátumú) DynamoDB itemek
     */
    public static function each(DynamoDbClient $client, string $operation, array $params): Generator
    {
        $lastEvaluatedKey = null;

        do {
            if ($lastEvaluatedKey) {
                $params['ExclusiveStartKey'] = $lastEvaluatedKey;
            }

            $result = $client->{$operation}($params);

            foreach ($result['Items'] as $item) {
                yield $item;
            }

            $lastEvaluatedKey = $result['LastEvaluatedKey'] ?? null;
        } while ($lastEvaluatedKey);
    }
}
