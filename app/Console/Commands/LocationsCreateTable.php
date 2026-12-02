<?php

namespace App\Console\Commands;

use App\Models\UserLocation;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A "user_locations" tábla a régiónkénti Postgres+PostGIS "locations"
 * kapcsolaton (config/database.php) - a "dynamodb:create-*-table" parancsok
 * mintáját követi (App\Console\Commands\DynamoDbCreateMatchesTable stb.):
 * idempotens, kézzel (deploy után egyszer) futtatandó parancs, NEM Laravel
 * migráció. Ennek két oka van:
 * - a `locations` egy MÁSIK adatbázis-motoron/clusteren van, mint a
 *   `migrations` ledger-t tartó default (`mysql`) kapcsolat;
 * - a teszt-suite `RefreshDatabase`-e minden teszt-processz indulásakor
 *   `migrate:fresh`-et futtat a default kapcsolaton - ha ez a tábla egy
 *   sima migráció lenne, a `locations` Postgres (ami, a sqlite :memory:
 *   default kapcsolattal ellentétben, NEM ephemeral) minden újbóli
 *   teszt-futtatáskor "relation already exists" hibával elhasalna.
 */
class LocationsCreateTable extends Command
{
    protected $signature = 'locations:create-table';

    protected $description = 'Létrehozza a "user_locations" táblát (PostGIS extension + GiST index) a "locations" Postgres kapcsolaton, ha még nem létezik.';

    public function handle(): int
    {
        DB::connection('locations')->statement('CREATE EXTENSION IF NOT EXISTS postgis');

        $this->applyRoleSessionDefaults();

        // Teszt-módban "user_locations_test", Dusk alatt "user_locations_dusk" -
        // lásd App\Models\Concerns\UsesTestScopedTable.
        $tableName = (new UserLocation)->getTable();

        if (Schema::connection('locations')->hasTable($tableName)) {
            $this->info("A \"{$tableName}\" tábla már létezik.");

            return self::SUCCESS;
        }

        Schema::connection('locations')->create($tableName, function (Blueprint $table) {
            // Nem foreignId/constrained(): a users tábla egy MÁSIK
            // adatbázis-motoron (MySQL) van, cross-database FK nem
            // lehetséges - az alkalmazás-szintű konzisztenciáért lásd
            // App\Services\UserLocationService.
            $table->unsignedBigInteger('user_id')->primary();
            $table->double('latitude');
            $table->double('longitude');
            // Kézzel választott helyzet (csak Platinum, lásd
            // UserLocationService::setManualLocation()): amíg true, a
            // GPS-heartbeat nem írja felül a koordinátát. A manual_city_id a
            // választott város GeoNames-azonosítója (App\Support\Cities).
            $table->boolean('is_manual')->default(false);
            $table->unsignedInteger('manual_city_id')->nullable();
            // TimestampsTz (NEM a sima timestamps()) - Postgres-ben a
            // "timestamp with time zone" a natívan időzóna-tudatos típus
            // (MySQL-ben nincs ilyen, ott az UTC-konvenció betartása az
            // egyetlen védelem - lásd config/database.php "mysql"
            // kapcsolat "timezone" kulcsa). Az app mindenhol UTC-ben tárol,
            // ez a típus explicitté teszi ezt magában a sémában is.
            $table->timestampsTz();
        });

        // Generated stored geography oszlop, mindig szinkronban a
        // latitude/longitude-dzsal - a radius-lekérdezés (ST_DWithin, lásd
        // UserLocationService::nearbyUserIds()) ezen fut, a GiST index
        // teszi gyorssá.
        DB::connection('locations')->statement(<<<SQL
            ALTER TABLE {$tableName}
            ADD COLUMN geo geography(Point, 4326)
            GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)::geography) STORED
        SQL);

        DB::connection('locations')->statement(
            "CREATE INDEX {$tableName}_geo_gix ON {$tableName} USING GIST (geo)"
        );

        $this->info("A \"{$tableName}\" tábla létrejött.");

        return self::SUCCESS;
    }

    /**
     * Az app szerepkörének alapértelmezett időzónája és search_path-ja ebben
     * az adatbázisban - ugyanaz, amit a Laravel kapcsolódáskor SET-tel állítana
     * be (config/database.php "locations"). RDS Proxy mögött a SET-eket
     * kikapcsoljuk (LOCATION_DB_SESSION_SETTINGS=false), mert azok a
     * kapcsolatot a klienshez kötnék; ilyenkor ez adja ugyanezt. Idempotens,
     * és a már létező táblánál is lefut, hogy egy meglévő környezet is
     * megkapja. Csak az új kapcsolatokra hat.
     */
    private function applyRoleSessionDefaults(): void
    {
        $connection = DB::connection('locations');
        $database = $connection->getDatabaseName();

        $connection->statement("ALTER ROLE CURRENT_USER IN DATABASE \"{$database}\" SET timezone TO 'UTC'");
        $connection->statement("ALTER ROLE CURRENT_USER IN DATABASE \"{$database}\" SET search_path TO public");
    }
}
