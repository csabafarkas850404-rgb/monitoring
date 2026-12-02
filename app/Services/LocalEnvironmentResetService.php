<?php

namespace App\Services;

use App\Enums\LegalResetMode;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Support\DynamoDbTableProtection;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Database\Seeders\FaqSeeder;
use Database\Seeders\LegalComplianceSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * A lokális fejlesztői környezet "tiszta lapra" állítása, hogy egy tesztelési
 * kör elejéről megismételhető legyen (lásd AdminLocalResetController és a
 * local:reset parancs):
 *
 * 1. a MySQL minden táblája kiürül (a PRESERVED_TABLES kivételével),
 * 2. a DynamoDB-táblák törlődnek és üresen újra létrejönnek,
 * 3. a kezdő Superadmin (config('auth.initial_admin')) újra felvételre kerül,
 *    a jogi alapadatok pedig a LegalResetMode szerint: visszatöltődnek a
 *    törlés előtti állapotukból, vagy a LegalComplianceSeeder tölti fel őket,
 *    vagy üresen maradnak,
 * 4. a GYIK tartalma (faq_categories/faq_items) megmarad - ha üres, a
 *    FaqSeeder tölti fel,
 * 5. a Redis (session, cache, queue) és a cache teljesen kiürül.
 *
 * A Postgres "locations" kapcsolat (városlista) szándékosan kimarad: az
 * statikus referencia-adat, drága újraépíteni (locations:build-city-list),
 * és nem tesztelési állapot.
 *
 * Kettős védelem: csak APP_ENV=local alatt fut, ÉS csak DynamoDB Local
 * endpoint mellett - egy valódi AWS-re mutató (de local-nak címkézett)
 * környezetben megtagadja a törlést.
 */
class LocalEnvironmentResetService
{
    /**
     * A reset mellett kiürített, de a `migrations` verziótáblát nem érintő
     * Redis-kapcsolatok (a region_* kapcsolatok helyben nincsenek beállítva).
     */
    private const array REDIS_CONNECTIONS = ['default', 'cache'];

    /**
     * A megtartható jogi alapadat-táblák, FK-sorrendben (a visszatöltés is
     * ebben a sorrendben megy, az azonosítókkal együtt).
     *
     * @var list<string>
     */
    public const array LEGAL_TABLES = ['legal_regions', 'legal_countries', 'legal_documents', 'legal_document_countries'];

    /**
     * A reset által nem ürített MySQL táblák: a `migrations` verziótábla, és
     * a GYIK tartalma - az nem tesztelési állapot, hanem (adminból is
     * szerkeszthető) tartalom, a publikált S3 példánya pedig a reset után is
     * megmaradna, így a kettő elszakadna egymástól.
     *
     * @var list<string>
     */
    public const array PRESERVED_TABLES = ['migrations', 'faq_categories', 'faq_items'];

    /**
     * @return list<string> az elvégzett lépések rövid leírása
     */
    public function reset(LegalResetMode $legalMode = LegalResetMode::Keep): array
    {
        $this->assertSafeToReset();

        $steps = [];

        // A törlés ELŐTT olvassuk ki: ha ez hibára fut, még semmi nem veszett el.
        $legalSnapshot = $legalMode === LegalResetMode::Keep ? $this->snapshotLegalTables() : [];

        $steps[] = __('admin.test_local_reset.step_mysql', ['count' => $this->truncateMysqlTables()]);
        $steps[] = __('admin.test_local_reset.step_dynamodb', ['count' => $this->recreateDynamoDbTables()]);

        $this->seedInitialAdmin();
        $steps[] = __('admin.test_local_reset.step_admin', ['email' => config('auth.initial_admin.email')]);

        if ($legalMode === LegalResetMode::Keep) {
            $steps[] = __('admin.test_local_reset.step_legal_kept', ['count' => $this->restoreLegalTables($legalSnapshot)]);
        } elseif ($legalMode === LegalResetMode::Seed) {
            Artisan::call('db:seed', ['--class' => LegalComplianceSeeder::class, '--force' => true]);
            $steps[] = __('admin.test_local_reset.step_legal');
        }

        $steps[] = $this->ensureFaqContent();

        $this->flushRedisAndCache();
        $steps[] = __('admin.test_local_reset.step_redis');

        return $steps;
    }

    public function assertSafeToReset(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('A reset csak APP_ENV=local mellett futtatható.');
        }

        if (DynamoDbTableProtection::isApplicable()) {
            throw new RuntimeException('A reset megtagadva: a DynamoDB nem DynamoDB Local (nincs endpoint), vagyis valódi AWS-t érintene.');
        }

        // Még a törlés ELŐTT: az INITIAL_ADMIN_EMAIL-nek nincs alapértéke, és az adatok
        // eltakarítása után már nem lehetne kezdő admint felvenni.
        if (blank(config('auth.initial_admin.email'))) {
            throw new RuntimeException('A reset megtagadva: az INITIAL_ADMIN_EMAIL nincs beállítva a .env fájlban, így nem lehetne kezdő Superadmint felvenni. Add meg (pl. INITIAL_ADMIN_EMAIL=admin@example.com), majd futtasd újra.');
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>> táblanév => sorok
     */
    public function snapshotLegalTables(): array
    {
        $snapshot = [];

        foreach (self::LEGAL_TABLES as $table) {
            $snapshot[$table] = DB::table($table)->get()->map(fn (object $row) => (array) $row)->all();
        }

        return $snapshot;
    }

    /**
     * Az üres (truncate-elt) jogi táblákba visszatölti a snapshot sorait, az
     * eredeti azonosítókkal - így a dokumentumok url-jei (S3) és a
     * kapcsolatok érvényesek maradnak.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     * @return int a visszatöltött sorok száma
     */
    public function restoreLegalTables(array $snapshot): int
    {
        $restored = 0;

        foreach (self::LEGAL_TABLES as $table) {
            foreach (array_chunk($snapshot[$table] ?? [], 100) as $rows) {
                DB::table($table)->insert($rows);
                $restored += count($rows);
            }
        }

        return $restored;
    }

    private function truncateMysqlTables(): int
    {
        // A schema-szűrés nélküli getTables() MySQL-en az összes adatbázis
        // (base_saas_test, base_saas_dusk is) tábláit visszaadná.
        $tables = collect(Schema::getTables(schema: DB::connection()->getDatabaseName()))
            ->pluck('name')
            ->reject(fn (string $table) => in_array($table, self::PRESERVED_TABLES, true))
            ->values();

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $tables->count();
    }

    /**
     * A GYIK-táblákat a reset nem üríti (lásd PRESERVED_TABLES) - ha mégis
     * üresek (pl. friss adatbázis), a FaqSeeder tölti fel őket.
     *
     * @return string az elvégzett lépés leírása
     */
    public function ensureFaqContent(): string
    {
        if (FaqCategory::query()->exists()) {
            return __('admin.test_local_reset.step_faq_kept', ['count' => FaqItem::query()->count()]);
        }

        Artisan::call('db:seed', ['--class' => FaqSeeder::class, '--force' => true]);

        return __('admin.test_local_reset.step_faq_seeded', ['count' => FaqItem::query()->count()]);
    }

    private function recreateDynamoDbTables(): int
    {
        $client = DynamoDb::client();
        $tables = DynamoDbTableProtection::tables();

        foreach ($tables as $table) {
            try {
                $client->deleteTable(['TableName' => $table]);
                $client->waitUntil('TableNotExists', ['TableName' => $table]);
            } catch (DynamoDbException $exception) {
                if ($exception->getAwsErrorCode() !== 'ResourceNotFoundException') {
                    throw $exception;
                }
            }
        }

        Artisan::call('dynamodb:create-tables');

        return count($tables);
    }

    /**
     * A kezdő Superadmin felvétele ugyanazzal a logikával, mint az első éles
     * `migrate`-nél (lásd a migráció docblockját) - a fájl betöltése és az
     * up() hívása ugyanaz, mint az InitialAdminMigrationTest-ben.
     */
    private function seedInitialAdmin(): void
    {
        $migration = require database_path('migrations/2026_09_25_145837_create_initial_admin_user.php');
        $migration->up();

        $email = config('auth.initial_admin.email');

        if (blank($email) || ! DB::table('users')->where('email', $email)->exists()) {
            throw new RuntimeException('A kezdő admin nem jött létre - ellenőrizd az INITIAL_ADMIN_EMAIL és INITIAL_ADMIN_PASSWORD beállítást a .env fájlban.');
        }
    }

    private function flushRedisAndCache(): void
    {
        foreach (self::REDIS_CONNECTIONS as $connection) {
            Redis::connection($connection)->flushdb();
        }

        Cache::flush();
    }
}
