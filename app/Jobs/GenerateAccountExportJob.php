<?php

namespace App\Jobs;

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Models\User;
use App\Notifications\AccountExportReadyNotification;
use App\Services\AccountExportService;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A GDPR adatexport (15., 20. cikk) fájlának előállítása a háttérben - lásd
 * AccountExportRequestService. A JSON-t előbb egy helyi ideiglenes fájlba írja
 * (AccountExportService::writeTo(), lapozva olvasott üzenetekkel), majd
 * streamként tölti fel a config('account-export.disk') diszkre, így a
 * memóriahasználat nem függ a fiók méretétől.
 *
 * Csak a user azonosítóját viszi, és újra betölti a usert (és az export sorát):
 * ha közben törölték a fiókot, csendben leáll. Az objektumkulcs a konstruktorban
 * dől el, így egy újrapróbálás ugyanazt a kulcsot írja felül, és a failed() tudja,
 * mit kell takarítania.
 */
class GenerateAccountExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    public int $timeout;

    public readonly string $objectKey;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue(Queues::DEFAULT);

        $this->tries = (int) config('account-export.tries');
        $this->timeout = (int) config('account-export.timeout');
        $this->objectKey = "account-exports/{$userId}/".Str::uuid().'.json';
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return config('account-export.backoff');
    }

    public function handle(AccountExportService $exportService): void
    {
        $user = User::query()->find($this->userId);
        $export = AccountExport::query()->find($this->userId);

        if ($user === null || $export === null) {
            return;
        }

        // Egy már lezárt (pl. dupla kézbesített) job nem írja újra a fájlt.
        if (! in_array($export->status, [AccountExportStatus::Pending, AccountExportStatus::Processing], true)) {
            return;
        }

        $export->forceFill(['status' => AccountExportStatus::Processing])->save();

        $disk = Storage::disk(config('account-export.disk'));
        $tempPath = tempnam(sys_get_temp_dir(), 'account-export-');

        try {
            $size = $this->writeTempFile($exportService, $user, $tempPath);
            $this->upload($disk, $tempPath);
        } finally {
            @unlink($tempPath);
        }

        $oldPath = $export->path;
        $completedAt = now();

        // Feltételes frissítés: ha a sort közben törölték (fióktörlés), a feltöltött fájl árva lenne.
        $updated = AccountExport::query()->whereKey($this->userId)->update([
            'status' => AccountExportStatus::Ready,
            'path' => $this->objectKey,
            'size_bytes' => $size,
            'completed_at' => $completedAt,
            'expires_at' => $completedAt->copy()->addDays((int) config('account-export.retention_days')),
            'updated_at' => $completedAt,
        ]);

        if ($updated === 0) {
            $disk->delete($this->objectKey);

            return;
        }

        // Az előző fájlt csak az új megírása után töröljük.
        if ($oldPath !== null && $oldPath !== $this->objectKey) {
            $disk->delete($oldPath);
        }

        $user->notify(new AccountExportReadyNotification($export->refresh()));
    }

    /**
     * Minden próbálkozás kifogyott: Failed állapot, és nem marad részleges fájl (sem az
     * új, sem az újrakérés által felváltott előző).
     */
    public function failed(Throwable $exception): void
    {
        $export = AccountExport::query()->find($this->userId);

        $disk = Storage::disk(config('account-export.disk'));
        $disk->delete($this->objectKey);

        if ($export === null) {
            return;
        }

        if ($export->path !== null) {
            $disk->delete($export->path);
        }

        $export->forceFill([
            'status' => AccountExportStatus::Failed,
            'path' => null,
            'size_bytes' => null,
            'completed_at' => null,
            'expires_at' => null,
        ])->save();
    }

    private function writeTempFile(AccountExportService $exportService, User $user, string $tempPath): int
    {
        $handle = fopen($tempPath, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Nem sikerült megnyitni az ideiglenes exportfájlt.');
        }

        try {
            $exportService->writeTo($user, $handle);
        } finally {
            fclose($handle);
        }

        clearstatcache(true, $tempPath);

        return (int) filesize($tempPath);
    }

    private function upload(FilesystemAdapter $disk, string $tempPath): void
    {
        $handle = fopen($tempPath, 'rb');

        try {
            // A disk 'throw' => false (lásd config/filesystems.php), ezért a hibát itt kell dobni,
            // hogy a queue újrapróbálja.
            $written = $disk->writeStream($this->objectKey, $handle, ['ContentType' => 'application/json']);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        if (! $written) {
            throw new RuntimeException("Nem sikerült a(z) \"{$this->objectKey}\" exportfájlt a diszkre írni (user id: {$this->userId}).");
        }
    }
}
