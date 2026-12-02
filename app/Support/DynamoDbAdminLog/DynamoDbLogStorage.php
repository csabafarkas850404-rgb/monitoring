<?php

namespace App\Support\DynamoDbAdminLog;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;

/**
 * Az App\Support\SqlCacheAdminLog\SqlCacheLogStorage mintájára - egy fájl / kérés,
 * fájlnév = időbélyeg + trace ID, hogy a paginate() mtime szerint tudjon
 * rendezni fájlrendszer-szintű listázással (nincs adatbázis-tábla emiatt).
 */
final class DynamoDbLogStorage
{
    private string $storagePath;

    public function __construct()
    {
        $this->storagePath = config('dynamodb-admin-log.storage_path', storage_path('dynamodb-admin-log'));
    }

    public function save(DynamoDbRequestLogContext $context): void
    {
        if (! File::isDirectory($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true, true);
        }

        // JSON_INVALID_UTF8_SUBSTITUTE: a DynamoDB binary (B) attribútumok
        // nyers, nem-UTF8 stringek lehetnek - enélkül egyetlen ilyen mező
        // az egész naplóbejegyzés elvesztését okozná (json_encode false-t adna).
        $json = json_encode($context->toArray(), JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            return;
        }

        $filename = sprintf('%s/%s_%s.json', $this->storagePath, (int) ($context->startTime * 1000), $context->traceId);
        File::put($filename, $json);
    }

    public function paginate(int $perPage, int $page): LengthAwarePaginator
    {
        if (! File::isDirectory($this->storagePath)) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $files = File::files($this->storagePath);

        usort($files, fn ($a, $b) => $b->getMTime() <=> $a->getMTime());

        $total = count($files);
        $offset = ($page - 1) * $perPage;
        $slicedFiles = array_slice($files, $offset, $perPage);

        $items = [];
        foreach ($slicedFiles as $file) {
            $data = json_decode(File::get($file->getPathname()), true);
            if ($data) {
                $items[] = DynamoDbRequestLogContext::fromArray($data);
            }
        }

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    public function findByTraceId(string $traceId): ?DynamoDbRequestLogContext
    {
        if (! File::isDirectory($this->storagePath)) {
            return null;
        }

        foreach (File::files($this->storagePath) as $file) {
            if (str_contains($file->getFilename(), $traceId)) {
                $data = json_decode(File::get($file->getPathname()), true);

                return $data ? DynamoDbRequestLogContext::fromArray($data) : null;
            }
        }

        return null;
    }

    /**
     * Több trace ID-t EGYETLEN könyvtárlistázással old fel (nem N×
     * File::files()-t, mint N× findByTraceId() hívás tenne) - lásd
     * App\Http\Controllers\Admin\AdminRequestLogController::index(), ami egy
     * oldalnyi (alapból 15) sorhoz kér le DynamoDB-műveletszámot egyszerre.
     *
     * @param  string[]  $traceIds
     * @return array<string, DynamoDbRequestLogContext> trace ID szerint kulcsolva
     */
    public function findByTraceIds(array $traceIds): array
    {
        if (! File::isDirectory($this->storagePath) || empty($traceIds)) {
            return [];
        }

        $wanted = array_flip($traceIds);
        $contexts = [];

        foreach (File::files($this->storagePath) as $file) {
            // Fájlnév formátum (lásd save()): "{startTimeMs}_{traceId}.json".
            $traceId = preg_replace('/^\d+_/', '', $file->getFilenameWithoutExtension());

            if (! isset($wanted[$traceId])) {
                continue;
            }

            $data = json_decode(File::get($file->getPathname()), true);
            if ($data) {
                $contexts[$traceId] = DynamoDbRequestLogContext::fromArray($data);
            }
        }

        return $contexts;
    }

    /**
     * @return int a törölt bejegyzések száma
     */
    public function prune(int $days): int
    {
        if (! File::isDirectory($this->storagePath)) {
            return 0;
        }

        $cutoff = now()->subDays($days)->getTimestamp();
        $deleted = 0;

        foreach (File::files($this->storagePath) as $file) {
            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Az admin "Összes törlése" gombja hívja (lásd
     * App\Http\Controllers\Admin\AdminDynamoDbLogController::clear()) -
     * korra való tekintet nélkül minden bejegyzést töröl, szemben a
     * fenti, retention_days-alapú prune()-nal.
     *
     * @return int a törölt bejegyzések száma
     */
    public function clear(): int
    {
        if (! File::isDirectory($this->storagePath)) {
            return 0;
        }

        $deleted = 0;

        foreach (File::files($this->storagePath) as $file) {
            File::delete($file->getPathname());
            $deleted++;
        }

        return $deleted;
    }
}
