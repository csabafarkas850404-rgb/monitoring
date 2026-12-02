<?php

namespace App\Support;

use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Több DynamoDB elem beolvasása kulcs alapján BatchGetItem-mel (hívásonként
 * legfeljebb 100 kulcs), a fel nem dolgozott (UnprocessedKeys) kulcsok
 * újrakérésével - a baopham findMany() egyetlen hívást küld, így 100
 * kulcs felett hibát ad, és az UnprocessedKeys-t csendben elhagyja. Az
 * írási párja: App\Support\DynamoBatchWrite.
 */
class DynamoBatchGet
{
    /**
     * A BatchGetItem hívásonkénti kulcsszám-korlátja.
     */
    private const int BATCH_SIZE = 100;

    /**
     * Ennyi próbálkozás után dob, ha a DynamoDB (pl. throttling miatt)
     * továbbra is visszaad fel nem dolgozott kulcsokat.
     */
    private const int MAX_ATTEMPTS = 5;

    /**
     * A megadott kulcsú elemek modellként, a $prototype táblájából és
     * kapcsolatán át. A sorrend nem követi a kulcsokét (a BatchGetItem nem
     * garantál sorrendet), a nem létező kulcsok egyszerűen kimaradnak.
     *
     * @param  iterable<array<string, mixed>>  $keys  pl. [['match_id' => ..., 'sort_key' => ...], ...]
     * @return Collection<int, DynamoDbModel>
     *
     * @throws RuntimeException ha MAX_ATTEMPTS próbálkozás után is maradt fel nem dolgozott kulcs
     */
    public static function models(DynamoDbModel $prototype, iterable $keys): Collection
    {
        $client = $prototype->getClient();
        $table = $prototype->getTable();
        $models = collect();

        foreach (collect($keys)->chunk(self::BATCH_SIZE) as $chunk) {
            $pending = $chunk->map(fn (array $key) => DynamoDb::marshalItem($key))->values()->all();

            for ($attempt = 1; $pending !== []; $attempt++) {
                if ($attempt > self::MAX_ATTEMPTS) {
                    throw new RuntimeException(sprintf(
                        'DynamoDB BatchGetItem: %d kulcs %d próbálkozás után sem olvasható a(z) "%s" táblából.',
                        count($pending),
                        self::MAX_ATTEMPTS,
                        $table,
                    ));
                }

                if ($attempt > 1) {
                    // Exponenciális visszalépés, mint a DynamoBatchWrite-ban.
                    Sleep::for(50 * 2 ** ($attempt - 2))->milliseconds();
                }

                $result = $client->batchGetItem(['RequestItems' => [$table => ['Keys' => $pending]]]);

                foreach ($result['Responses'][$table] ?? [] as $item) {
                    $models->push($prototype->newInstance([], true)->setRawAttributes(DynamoDb::unmarshalItem($item), true));
                }

                $pending = $result['UnprocessedKeys'][$table]['Keys'] ?? [];
            }
        }

        return $models;
    }
}
