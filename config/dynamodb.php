<?php

/*
|--------------------------------------------------------------------------
| HTTP timeout (másodperc)
|--------------------------------------------------------------------------
|
| Az AWS SDK alapból nem ad timeoutot - egy beragadt DynamoDB-hívás egy
| php-fpm workert a request_terminate_timeout-ig lefogna. Egy DynamoDB
| API-hívás (Query-lap, BatchWriteItem) normálisan ezredmásodpercek alatt
| lefut; a timeout csak a hálózati/AWS-oldali beragadás ellen véd. Minden
| lenti kapcsolat megkapja (a baopham csomag a kapcsolat konfigját adja át a
| DynamoDbClient konstruktorának).
*/
$httpOptions = [
    'connect_timeout' => (float) env('DYNAMODB_HTTP_CONNECT_TIMEOUT', 2),
    'timeout' => (float) env('DYNAMODB_HTTP_TIMEOUT', 5),
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default DynamoDb Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the DynamoDb connections below you wish
    | to use as your default connection for all DynamoDb work.
    */

    'default' => env('DYNAMODB_CONNECTION', 'aws'),

    /*
    |--------------------------------------------------------------------------
    | Tábla-név előtag (környezetek elkülönítése)
    |--------------------------------------------------------------------------
    |
    | Ezt az előtagot kapja MINDEN DynamoDB-tábla neve (lásd
    | App\Models\Concerns\UsesTestScopedDynamoTable), pl.
    | DYNAMODB_TABLE_PREFIX=development_ mellett a "messages" tábla
    | "development_messages". Akkor kell, ha két környezet (pl. production és
    | development) UGYANABBAN az AWS accountban fut, különben ugyanazokat a
    | táblákat írnák. Élesben (és lokálban) üresen marad: a táblanevek nem
    | változnak. Egy környezeten belül nem módosítható utólag: az új előtag
    | új, üres táblákat jelent (a dynamodb:create-tables hozza létre őket).
    |
    | Az előtag végén legyen "_", és egyetlen táblanév se kezdődjön vele.
    */
    'table_prefix' => env('DYNAMODB_TABLE_PREFIX', ''),

    /*
    |--------------------------------------------------------------------------
    | DynamoDb Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the DynamoDb connections setup for your application.
    |
    | Most of the connection's config will be fed directly to AwsClient
    | constructor http://docs.aws.amazon.com/aws-sdk-php/v3/api/class-Aws.AwsClient.html#___construct
    */

    'connections' => [
        'aws' => [
            'credentials' => [
                'key' => env('DYNAMODB_KEY', env('AWS_ACCESS_KEY_ID')),
                'secret' => env('DYNAMODB_SECRET', env('AWS_SECRET_ACCESS_KEY')),
                // If using as an assumed IAM role, you can also use the `token` parameter
                'token' => env('AWS_SESSION_TOKEN'),
            ],
            'region' => env('DYNAMODB_REGION', env('AWS_DEFAULT_REGION')),
            // if true, it will use Laravel Log.
            // For advanced options, see http://docs.aws.amazon.com/aws-sdk-php/v3/guide/guide/configuration.html
            'debug' => env('DYNAMODB_DEBUG'),
            'http' => $httpOptions,
        ],
        'aws_iam_role' => [
            'region' => env('DYNAMODB_REGION'),
            'debug' => env('DYNAMODB_DEBUG'),
            'http' => $httpOptions,
        ],
        // A "region_eu"/"region_us" kapcsolat CSAK a MÁSIK régióból nézve
        // releváns - lásd config/region-guard.php "dynamodb_connections" és
        // /admin/docs/chat 1.5 pont. A saját régió messages táblájához továbbra
        // is a fenti "aws"/"aws_iam_role" kapcsolat való (DYNAMODB_CONNECTION).
        // Explicit kulcs/secret párral dolgoznak (nem IAM role assumption),
        // mert a két deployment között nincs kiépítve cross-account/
        // cross-region IAM trust - ugyanaz a minta, mint a
        // config/database.php "region_eu"/"region_us" Redis kapcsolatai
        // (saját hitelesítő adat, nem a futó ECS task role-ja).
        'region_eu' => [
            'credentials' => [
                'key' => env('DYNAMODB_EU_KEY'),
                'secret' => env('DYNAMODB_EU_SECRET'),
            ],
            'region' => env('DYNAMODB_EU_REGION'),
            'endpoint' => env('DYNAMODB_EU_ENDPOINT'),
            'debug' => env('DYNAMODB_DEBUG'),
            'http' => $httpOptions,
        ],

        'region_us' => [
            'credentials' => [
                'key' => env('DYNAMODB_US_KEY'),
                'secret' => env('DYNAMODB_US_SECRET'),
            ],
            'region' => env('DYNAMODB_US_REGION'),
            'endpoint' => env('DYNAMODB_US_ENDPOINT'),
            'debug' => env('DYNAMODB_DEBUG'),
            'http' => $httpOptions,
        ],

        'local' => [
            'credentials' => [
                'key' => 'dynamodblocal',
                'secret' => 'secret',
            ],
            'region' => 'stub',
            // see http://docs.aws.amazon.com/amazondynamodb/latest/developerguide/Tools.DynamoDBLocal.html
            'endpoint' => env('DYNAMODB_LOCAL_ENDPOINT'),
            'debug' => env('DYNAMODB_DEBUG', false),
            'http' => $httpOptions,
        ],
        'test' => [
            'credentials' => [
                'key' => 'dynamodblocal',
                'secret' => 'secret',
            ],
            'region' => 'test',
            'endpoint' => env('DYNAMODB_LOCAL_ENDPOINT'),
            'debug' => env('DYNAMODB_DEBUG', false),
            'http' => $httpOptions,
        ],
    ],
];
