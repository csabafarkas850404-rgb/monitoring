<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Végigteszteli a config/filesystems.php-ban definiált összes S3 diszket egy
 * apró, egyszer használatos teszt-fájllal: feltölti, visszaolvassa (a
 * tartalom egyezését ellenőrizve), a publikus diszkeknél HTTP-n keresztül is
 * lekéri a végleges URL-t (ez az egyetlen mód, amivel kiderül, ha az
 * Object Ownership/ACL vagy a Block Public Access beállítás mégis
 * elutasítja a publikus olvasást annak ellenére, hogy maga a feltöltés
 * sikeresnek tűnt), majd törli a fájlt.
 *
 * Szándékosan a Storage-rétegen teszt, NEM az egyes feature-flow-kon (pl.
 * AvatarService::storeUpload(), ArchiveInvoicePdfJob) keresztül - azok
 * üzleti logikát (kép-konverzió, számla-objektum, stb.) is igényelnének,
 * miközben ami itt ténylegesen kérdéses, az kizárólag az AWS
 * hitelesítő adatok / bucket / jogosultságok helyessége.
 */
class TestFileUploadsCommand extends Command
{
    protected $signature = 'storage:test-uploads {--keep : A teszt-fájlokat NE törölje le a végén - hasznos, ha az AWS konzolban is meg akarod nézni őket.}';

    protected $description = 'Teszteli, hogy minden konfigurált S3 diszkre valóban lehet feltölteni, visszaolvasni és (publikus diszkeknél) HTTP-n elérni a fájlt.';

    /**
     * disk => [label, publikus-e (lásd config/filesystems.php "visibility"
     * kulcsa - csak ott igaz, ahol ténylegesen "public" van beállítva)].
     * A "s3" (jogi dokumentumok) diszknek nincs explicit visibility-je a
     * configban, ezért itt sem publikusként kezeljük - csak írás/olvasás/
     * törlés tesztelünk rajta, HTTP-elérhetőséget nem. (A publikált jogi
     * dokumentumokat a LegalDocumentPublisher fájlonként "public"-ként tölti fel.)
     *
     * @var array<string, array{label: string, public: bool}>
     */
    private const array DISKS = [
        's3' => ['label' => 'Általános / jogi dokumentumok', 'public' => false],
        's3_assets' => ['label' => 'Statikus asset-ek (Vite build, images)', 'public' => true],
        's3_avatars' => ['label' => 'Feltöltött profilfotók', 'public' => true],
        's3_audits' => ['label' => 'Audit log archívum', 'public' => false],
        's3_invoices' => ['label' => 'Számla PDF archívum', 'public' => false],
        's3_exports' => ['label' => 'GDPR adatexport fájlok', 'public' => false],
    ];

    public function handle(): int
    {
        $keep = (bool) $this->option('keep');
        $rows = [];
        $allOk = true;

        foreach (self::DISKS as $diskName => $meta) {
            [$status, $detail] = $this->testDisk($diskName, $meta['public'], $keep);

            if ($status !== 'OK') {
                $allOk = false;
            }

            $rows[] = [$diskName, $meta['label'], $meta['public'] ? 'igen' : 'nem', $status, $detail];
        }

        $this->table(['Disk', 'Cél', 'Publikus?', 'Eredmény', 'Részlet'], $rows);

        if ($keep) {
            $this->comment('--keep megadva - a teszt-fájlok (diagnostics/*.txt) a bucket(ek)ben maradtak, nézd meg az AWS konzolban.');
        }

        if (! $allOk) {
            $this->error('Legalább egy diszk tesztje sikertelen - lásd a fenti táblázat "Részlet" oszlopát.');

            return self::FAILURE;
        }

        $this->info('Minden diszk feltöltési tesztje sikeres.');

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: string} [státusz, részletező üzenet]
     */
    private function testDisk(string $diskName, bool $expectPublic, bool $keep): array
    {
        $disk = Storage::disk($diskName);
        $path = 'diagnostics/'.now()->format('Ymd-His').'-'.Str::random(8).'.txt';
        $content = config('app.slug').' storage:test-uploads - '.now()->toIso8601String();

        try {
            if (! $disk->put($path, $content)) {
                return ['HIBA', 'A put() false-t adott vissza - hiányzó/hibás AWS hitelesítő adat vagy bucket (lásd .env AWS_* változók).'];
            }

            if (! $disk->exists($path)) {
                return ['HIBA', 'Feltöltés után az exists() nem találja a fájlt.'];
            }

            if ($disk->get($path) !== $content) {
                return ['HIBA', 'A visszaolvasott tartalom nem egyezik a feltöltöttel.'];
            }

            if ($expectPublic) {
                $publicCheck = $this->assertPubliclyReachable($disk->url($path));

                if ($publicCheck !== null) {
                    return ['HIBA', $publicCheck];
                }
            }

            return ['OK', $expectPublic ? 'Írás/olvasás rendben, publikus URL is elérhető.' : 'Írás/olvasás rendben.'];
        } catch (Throwable $e) {
            return ['HIBA', Str::limit($e->getMessage(), 150)];
        } finally {
            if (! $keep) {
                try {
                    $disk->delete($path);
                } catch (Throwable) {
                    // A takarítás hibája nem bukhatja el a teszt eredményét -
                    // egy árva diagnosztikai fájl a bucketben ártalmatlan.
                }
            }
        }
    }

    private function assertPubliclyReachable(string $url): ?string
    {
        try {
            $response = Http::timeout(5)->get($url);
        } catch (Throwable $e) {
            return "A publikus URL ({$url}) nem érhető el: ".Str::limit($e->getMessage(), 100);
        }

        if (! $response->ok()) {
            return "A publikus URL ({$url}) HTTP {$response->status()}-t adott vissza - ellenőrizd az Object Ownership (ACLs enabled) és a Block Public Access beállításokat.";
        }

        return null;
    }
}
