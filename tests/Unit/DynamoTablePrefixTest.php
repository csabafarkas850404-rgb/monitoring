<?php

namespace Tests\Unit;

use App\Console\Commands\DynamoDbCreateTables;
use App\Models\DynamoExternalApiLog;
use App\Models\DynamoUserNotification;
use App\Support\DynamoDbTableProtection;
use Tests\TestCase;

/**
 * A DYNAMODB_TABLE_PREFIX (config/dynamodb.php) minden DynamoDB-tábla nevét
 * megelőzi, így két környezet egy AWS accountban sem ugyanazt a táblát írja.
 */
class DynamoTablePrefixTest extends TestCase
{
    public function test_without_a_prefix_the_table_names_are_unchanged(): void
    {
        config(['dynamodb.table_prefix' => '']);

        $this->assertSame('notifications_test', (new DynamoUserNotification)->getTable());
    }

    public function test_the_prefix_comes_before_the_name_and_the_test_suffix(): void
    {
        config(['dynamodb.table_prefix' => 'development_']);

        $this->assertSame('development_notifications_test', (new DynamoUserNotification)->getTable());
        $this->assertSame('development_external_api_logs_test', (new DynamoExternalApiLog)->getTable());
    }

    public function test_every_dynamodb_table_gets_the_prefix(): void
    {
        config(['dynamodb.table_prefix' => 'development_']);

        foreach (DynamoDbTableProtection::tables() as $table) {
            $this->assertStringStartsWith('development_', $table);
        }
    }

    public function test_a_model_rehydrated_with_the_resolved_name_is_not_prefixed_twice(): void
    {
        config(['dynamodb.table_prefix' => 'development_']);
        $notification = new DynamoUserNotification;

        $notification->setTable($notification->getTable());

        $this->assertSame('development_notifications_test', $notification->getTable());
    }

    public function test_the_create_tables_command_covers_every_protected_table(): void
    {
        $this->assertCount(count(DynamoDbTableProtection::tables()), DynamoDbCreateTables::COMMANDS);
    }

    public function test_create_tables_creates_or_confirms_every_table(): void
    {
        $this->artisan('dynamodb:create-tables')
            ->expectsOutputToContain('external_api_logs_test')
            ->expectsOutputToContain('Minden DynamoDB tábla létrehozva/ellenőrizve.')
            ->assertSuccessful();
    }
}
