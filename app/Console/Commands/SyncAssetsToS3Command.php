<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A public/build (Vite build kimenet) és public/images tartalmát
 * felszinkronizálja az s3_assets diszkre (config/filesystems.php) - ez adja
 * a tényleges objektumokat ahhoz, amit ASSET_DRIVER=s3 esetén a
 * config('app.asset_url') (config/app.php) alapján az asset()/@vite hívások
 * URL-ként generálnak.
 *
 * Deploy pipeline-ban "npm run build" UTÁN, "php artisan config:cache"
 * ELŐTT kell futtatni (lásd /admin/docs/deploy-production 5. pont). ASSET_DRIVER=local
 * (alapértelmezett) esetén nincs teendő, a parancs figyelmeztetéssel no-op-ol.
 *
 * Nem inkrementális - minden futtatás felülír minden fájlt. A Vite
 * build-elt fájlnevei tartalom-hash-eltek, ezért egy változatlan fájl
 * újrafeltöltése ártalmatlan, csak nem a leghatékonyabb.
 */
class SyncAssetsToS3Command extends Command
{
    protected $signature = 'assets:sync-s3';

    protected $description = 'A public/build és public/images tartalmát felszinkronizálja az s3_assets diszkre (ASSET_DRIVER=s3 esetén).';

    /**
     * public/ alatti mappák, amik szinkronizálódnak - egyben a bucketen
     * belüli célútvonal prefixe is, hogy a generált URL-ek (public/-hoz
     * képesti relatív útvonal) találjanak.
     *
     * @var array<int, string>
     */
    private const array SYNCED_DIRECTORIES = ['build', 'images'];

    public function handle(): int
    {
        if (config('app.asset_driver') !== 's3') {
            $this->comment('ASSET_DRIVER nem "s3" - nincs teendő.');

            return self::SUCCESS;
        }

        $disk = Storage::disk('s3_assets');
        $uploaded = 0;

        foreach (self::SYNCED_DIRECTORIES as $directory) {
            $sourcePath = public_path($directory);

            if (! is_dir($sourcePath)) {
                continue;
            }

            foreach (File::allFiles($sourcePath) as $file) {
                $relativePath = $directory.'/'.str_replace('\\', '/', $file->getRelativePathname());

                $disk->put($relativePath, File::get($file->getPathname()));

                $uploaded++;
            }
        }

        if ($uploaded === 0) {
            $this->warn('Nem található feltöltendő fájl a public/build ill. public/images mappákban - futott előtte "npm run build"?');

            return self::SUCCESS;
        }

        $this->info("{$uploaded} fájl felszinkronizálva az s3_assets diszkre.");

        return self::SUCCESS;
    }
}
