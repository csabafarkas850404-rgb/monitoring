<?php

namespace Tests\Feature;

use App\Support\DynamoDbTableProtection;
use Aws\DynamoDb\DynamoDbClient;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\TestCase;

/**
 * A DynamoDB Local nem ismeri a PITR-t, ezért az AWS-hívásokat mock
 * klienssel ellenőrizzük.
 */
class DynamoDbTableProtectionTest extends TestCase
{
    public function test_it_applies_only_against_real_aws(): void
    {
        Config::set('dynamodb.default', 'local');
        Config::set('dynamodb.connections.local.endpoint', 'http://monitoring-dynamodb:8000');
        $this->assertFalse(DynamoDbTableProtection::isApplicable());

        Config::set('dynamodb.default', 'aws_iam_role');
        $this->assertTrue(DynamoDbTableProtection::isApplicable());
    }

    public function test_it_enables_deletion_protection_and_pitr_on_an_unprotected_table(): void
    {
        $client = Mockery::mock(DynamoDbClient::class);
        $client->shouldReceive('describeTable')->andReturn(['Table' => ['DeletionProtectionEnabled' => false]]);
        $client->shouldReceive('updateTable')->once()->with(['TableName' => 'matches', 'DeletionProtectionEnabled' => true]);
        $client->shouldReceive('waitUntil')->once();
        $client->shouldReceive('describeContinuousBackups')->andReturn([
            'ContinuousBackupsDescription' => ['PointInTimeRecoveryDescription' => ['PointInTimeRecoveryStatus' => 'DISABLED']],
        ]);
        $client->shouldReceive('updateContinuousBackups')->once()->with([
            'TableName' => 'matches',
            'PointInTimeRecoverySpecification' => ['PointInTimeRecoveryEnabled' => true],
        ]);

        $this->assertSame(['deletion protection', 'PITR'], DynamoDbTableProtection::apply($client, 'matches'));
    }

    public function test_it_changes_nothing_on_an_already_protected_table(): void
    {
        $client = Mockery::mock(DynamoDbClient::class);
        $client->shouldReceive('describeTable')->andReturn(['Table' => ['DeletionProtectionEnabled' => true]]);
        $client->shouldReceive('describeContinuousBackups')->andReturn([
            'ContinuousBackupsDescription' => ['PointInTimeRecoveryDescription' => ['PointInTimeRecoveryStatus' => 'ENABLED']],
        ]);
        $client->shouldNotReceive('updateTable');
        $client->shouldNotReceive('updateContinuousBackups');

        $this->assertSame([], DynamoDbTableProtection::apply($client, 'matches'));
    }
}
