<?php

namespace App\Console\Commands;

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Support\DataCenter;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * A lejárt GDPR adatexport fájlok (App\Jobs\GenerateAccountExportJob) törlése, és
 * a sorukkal együtt eltakarítása: a kész, lejárt exportok, valamint a
 * megőrzési idő óta Failed állapotban maradt sorok. A fájlok régiónként élnek,
 * ezért minden régió csak a saját region_code-jú sorait törli (a primary
 * régió a region_code nélküli, régi sorokat is). Az S3 lifecycle szabály
 * (booker-infra s3.tf) csak védőháló arra az esetre, ha ez a parancs nem futna.
 */
class PruneAccountExportsCommand extends Command
{
    protected $signature = 'account-exports:prune';

    protected $description = 'Törli a lejárt GDPR adatexport fájlokat és sorokat (a saját régió soraiból).';

    public function handle(): int
    {
        $disk = Storage::disk(config('account-export.disk'));
        $failedBefore = now()->subDays((int) config('account-export.retention_days'));
        $deleted = 0;
        $kept = 0;

        $this->ownRegionRows()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('status', AccountExportStatus::Ready->value)->where('expires_at', '<', now()))
                ->orWhere(fn (Builder $query) => $query->where('status', AccountExportStatus::Failed->value)->where('updated_at', '<', $failedBefore)))
            ->chunkById(100, function ($exports) use ($disk, &$deleted, &$kept): void {
                foreach ($exports as $export) {
                    // A fájl törlésének hibája esetén a sor marad, a következő futás újrapróbálja.
                    if ($export->path !== null && ! $disk->delete($export->path)) {
                        $kept++;

                        continue;
                    }

                    // Feltételes törlés: egy közben újrakért export sorát nem töröljük.
                    $deleted += AccountExport::query()
                        ->whereKey($export->user_id)
                        ->where('status', $export->status->value)
                        ->where('requested_at', $export->requested_at)
                        ->delete();
                }
            }, 'user_id');

        $this->info("{$deleted} lejárt adatexport törölve, {$kept} később újrapróbálva.");

        return self::SUCCESS;
    }

    /**
     * @return Builder<AccountExport>
     */
    private function ownRegionRows(): Builder
    {
        $region = config('region-guard.region');

        return AccountExport::query()->where(function (Builder $query) use ($region): void {
            if ($region) {
                $query->where('region_code', $region);

                if (DataCenter::isPrimary()) {
                    $query->orWhereNull('region_code');
                }

                return;
            }

            $query->whereNull('region_code');
        });
    }
}
