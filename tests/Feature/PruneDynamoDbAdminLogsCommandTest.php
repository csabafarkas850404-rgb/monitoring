<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A napi "dynamodb-admin-log:prune-logs" parancs - a fájl-alapú DynamoDB
 * admin napló (App\Support\DynamoDbAdminLog\DynamoDbLogStorage) régi
 * bejegyzéseit a fájl módosítási ideje alapján törli. Lásd
 * PruneSqlCacheAdminLogsCommandTest ugyanerről az SQL/cache naplónál.
 */
class PruneDynamoDbAdminLogsCommandTest extends TestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        parent::setUp();

        // Saját, ideiglenes könyvtár - a valódi storage/dynamodb-admin-log/-t
        // soha nem érintjük teszt közben.
        $this->storagePath = storage_path('framework/testing/dynamodb-admin-log-prune-test');
        File::deleteDirectory($this->storagePath);
        File::makeDirectory($this->storagePath, 0755, true, true);

        config(['dynamodb-admin-log.storage_path' => $this->storagePath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storagePath);

        parent::tearDown();
    }

    private function makeLogFile(string $name, int $daysOld): string
    {
        $path = "{$this->storagePath}/{$name}.json";
        File::put($path, '{}');
        touch($path, now()->subDays($daysOld)->getTimestamp());

        return $path;
    }

    public function test_it_deletes_only_files_older_than_the_configured_retention(): void
    {
        config(['dynamodb-admin-log.retention_days' => 7]);
        $old = $this->makeLogFile('old', 10);
        $fresh = $this->makeLogFile('fresh', 1);

        $this->artisan('dynamodb-admin-log:prune-logs')->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($fresh);
    }

    public function test_the_days_option_overrides_the_configured_retention(): void
    {
        config(['dynamodb-admin-log.retention_days' => 7]);
        $threeDaysOld = $this->makeLogFile('three-days', 3);
        $fresh = $this->makeLogFile('fresh', 1);

        $this->artisan('dynamodb-admin-log:prune-logs', ['--days' => 2])->assertSuccessful();

        $this->assertFileDoesNotExist($threeDaysOld);
        $this->assertFileExists($fresh);
    }

    public function test_a_missing_log_directory_is_not_an_error(): void
    {
        File::deleteDirectory($this->storagePath);

        $this->artisan('dynamodb-admin-log:prune-logs')->assertSuccessful();
    }
}
