<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lásd AppServiceProvider::boot() - élesben a destruktív adatbázis-
 * parancsok le vannak tiltva.
 */
class DestructiveDatabaseCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // A tiltás statikus állapot - ne szivárogjon át a többi tesztbe.
        DB::prohibitDestructiveCommands(false);

        parent::tearDown();
    }

    public function test_destructive_commands_are_prohibited_in_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->artisan('db:wipe', ['--force' => true])->assertFailed();
        $this->artisan('migrate:fresh', ['--force' => true])->assertFailed();
    }

    public function test_destructive_commands_stay_available_outside_production(): void
    {
        $this->app['env'] = 'development';
        (new AppServiceProvider($this->app))->boot();

        $this->artisan('migrate:rollback', ['--pretend' => true])->assertSuccessful();
    }
}
