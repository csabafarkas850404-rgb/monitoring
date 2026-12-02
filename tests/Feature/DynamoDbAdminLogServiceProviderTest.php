<?php

namespace Tests\Feature;

use App\Providers\DynamoDbAdminLogServiceProvider;
use App\Support\DynamoDbAdminLog\LoggingDynamoDbClientService;
use BaoPham\DynamoDb\DynamoDbClientInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A DynamoDB-műveletek (felhasználói adatokkal) admin naplója kizárólag
 * local/staging környezetben kapcsolhat be - élesben és tesztben soha.
 */
class DynamoDbAdminLogServiceProviderTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function environments(): array
    {
        return [
            'production' => ['production', true, false],
            'testing' => ['testing', true, false],
            'local' => ['local', true, true],
            'staging' => ['staging', true, true],
            'staging, switched off' => ['staging', false, false],
        ];
    }

    #[DataProvider('environments')]
    public function test_dynamodb_operations_are_logged_only_in_local_and_staging(string $environment, bool $enabled, bool $expectsLogging): void
    {
        config(['dynamodb-admin-log.enabled' => $enabled]);
        $this->app['env'] = $environment;

        (new DynamoDbAdminLogServiceProvider($this->app))->register();

        $this->assertSame($expectsLogging, $this->app->make(DynamoDbClientInterface::class) instanceof LoggingDynamoDbClientService);
    }
}
