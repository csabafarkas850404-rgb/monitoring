<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A "sql-cache-admin-log:prune-logs" parancs (App\Console\Commands\
 * PruneSqlCacheAdminLogsCommand) és a SqlCacheLogStorage::prune()
 * megőrzési ideje: a retention_days config és a --days kapcsoló.
 */
class PruneSqlCacheAdminLogsCommandTest extends TestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        parent::setUp();

        // Saját, ideiglenes könyvtár - a valódi storage/sql-cache-admin-log/-t soha
        // nem érintjük teszt közben.
        $this->storagePath = storage_path('framework/testing/sql-cache-admin-log-prune-test');
        File::deleteDirectory($this->storagePath);
        File::makeDirectory($this->storagePath, 0755, true, true);

        config(['sql-cache-admin-log.storage_path' => $this->storagePath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storagePath);

        parent::tearDown();
    }

    private function makeLogFile(string $name, int $daysOld): void
    {
        $path = "{$this->storagePath}/{$name}.json";
        File::put($path, '{}');
        touch($path, now()->subDays($daysOld)->getTimestamp());
    }

    public function test_it_deletes_only_files_older_than_the_configured_retention(): void
    {
        config(['sql-cache-admin-log.retention_days' => 7]);

        $this->makeLogFile('old', 10);
        $this->makeLogFile('fresh', 1);

        $this->artisan('sql-cache-admin-log:prune-logs')->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->storagePath}/old.json");
        $this->assertFileExists("{$this->storagePath}/fresh.json");
    }

    public function test_the_days_option_overrides_the_configured_retention(): void
    {
        config(['sql-cache-admin-log.retention_days' => 30]);

        $this->makeLogFile('two-days-old', 2);

        $this->artisan('sql-cache-admin-log:prune-logs', ['--days' => 1])->assertSuccessful();

        $this->assertFileDoesNotExist("{$this->storagePath}/two-days-old.json");
    }

    public function test_it_does_not_error_when_the_storage_directory_does_not_exist(): void
    {
        File::deleteDirectory($this->storagePath);

        $this->artisan('sql-cache-admin-log:prune-logs')->assertSuccessful();
    }
}
