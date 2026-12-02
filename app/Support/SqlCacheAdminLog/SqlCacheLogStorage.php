<?php

namespace App\Support\SqlCacheAdminLog;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;

/**
 * Az SQL/cache admin napló fájlalapú tárolója: kérésenként egy JSON fájl a
 * config('sql-cache-admin-log.storage_path') alatt. A save() semmilyen
 * módon nem takarít magától - lásd a prune()-t, amit a
 * sql-cache-admin-log:prune-logs parancs hív naponta (routes/console.php).
 *
 * Az SQL/cache napló két admin oldala (db-log, cache-log) UGYANEZT a
 * tárolót osztja (egy fájl hordozza a lekérdezéseket és a cache-
 * műveleteket is), ezért a clear() mindkettőt kiüríti.
 */
final class SqlCacheLogStorage
{
    private string $storagePath;

    public function __construct()
    {
        $this->storagePath = config('sql-cache-admin-log.storage_path', storage_path('sql-cache-admin-log'));
    }

    public function save(SqlCacheRequestLogContext $context): void
    {
        if (! File::isDirectory($this->storagePath)) {
            File::makeDirectory($this->storagePath, 0755, true, true);
        }

        $filename = sprintf('%s/%s_%s.json', $this->storagePath, (int) ($context->startTime * 1000), $context->traceId);
        File::put($filename, json_encode($context->toArray(), JSON_PRETTY_PRINT));
    }

    public function paginate(int $perPage, int $page): LengthAwarePaginator
    {
        if (! File::isDirectory($this->storagePath)) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $files = File::files($this->storagePath);

        // Időrendi sorrend csökkenőben (legújabb elöl)
        usort($files, fn ($a, $b) => $b->getMTime() <=> $a->getMTime());

        $total = count($files);
        $offset = ($page - 1) * $perPage;
        $slicedFiles = array_slice($files, $offset, $perPage);

        $items = [];
        foreach ($slicedFiles as $file) {
            $data = json_decode(File::get($file->getPathname()), true);
            if ($data) {
                $items[] = SqlCacheRequestLogContext::fromArray($data);
            }
        }

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    public function findByTraceId(string $traceId): ?SqlCacheRequestLogContext
    {
        if (! File::isDirectory($this->storagePath)) {
            return null;
        }

        foreach (File::files($this->storagePath) as $file) {
            if (str_contains($file->getFilename(), $traceId)) {
                $data = json_decode(File::get($file->getPathname()), true);

                return $data ? SqlCacheRequestLogContext::fromArray($data) : null;
            }
        }

        return null;
    }

    /**
     * Törli a $days napnál régebbi naplóbejegyzéseket.
     *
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
     * Az admin "Összes törlése" gombjai hívják - korra való tekintet nélkül
     * minden bejegyzést töröl, szemben a napalapú prune()-nal.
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
