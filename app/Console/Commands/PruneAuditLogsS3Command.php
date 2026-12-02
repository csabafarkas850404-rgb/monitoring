<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Törli az S3 audit-archívumból (lásd FlushAuditLogsToS3Command) a
 * `config('audit.s3_retention_days')`-nél régebbi, napi Hive-partíciókat
 * (audits/year=Y/month=M/day=D/...) - a DynamoDB "hot" másolatnak natív
 * TTL-je van (30 nap), az S3 archívumnak eddig nem volt semmilyen automatikus
 * törlése.
 *
 * A megőrzési idő alapból 365 nap (lásd config/audit.php - az üres vagy 0
 * env is ezt adja). A lenti `<= 0` védelem csak egy kódból felülírt config
 * ellen véd.
 *
 * Ütemezve fut (lásd routes/console.php) - a szerveren futnia kell a Laravel
 * scheduler cron belépési pontjának (`* * * * * php artisan schedule:run`).
 */
class PruneAuditLogsS3Command extends Command
{
    protected $signature = 'audit-logs:prune-s3';

    protected $description = 'Törli az S3 audit-archívum konfigurált megőrzési időnél régebbi, napi partícióit.';

    public function handle(): int
    {
        // Az env-ből string jön, és a "nincs beállítva" nem csak null lehet:
        // a booker-infra "0"-t, a booker-commands task definition és a
        // .env.example üres stringet ad át. Egy `=== null` vizsgálat ezeket
        // 0 napos megőrzésnek vette, és a mai nap kivételével a teljes
        // archívumot törölte volna.
        $retentionDays = (int) config('audit.s3_retention_days');

        if ($retentionDays <= 0) {
            $this->info('audit.s3_retention_days nincs beállítva vagy 0 (AUDIT_S3_RETENTION_DAYS env) - nem törlök semmit.');

            return self::SUCCESS;
        }

        $cutoff = Carbon::now()->subDays($retentionDays)->startOfDay();
        $disk = Storage::disk('s3_audits');
        $deletedPartitions = 0;

        foreach ($disk->directories('audits') as $yearDir) {
            $year = $this->extractSegmentValue($yearDir, 'year');

            if ($year === null) {
                continue;
            }

            foreach ($disk->directories($yearDir) as $monthDir) {
                $month = $this->extractSegmentValue($monthDir, 'month');

                if ($month === null) {
                    continue;
                }

                foreach ($disk->directories($monthDir) as $dayDir) {
                    $day = $this->extractSegmentValue($dayDir, 'day');

                    if ($day === null) {
                        continue;
                    }

                    $partitionDate = Carbon::createFromDate((int) $year, (int) $month, (int) $day)->startOfDay();

                    if ($partitionDate->lt($cutoff)) {
                        $disk->deleteDirectory($dayDir);
                        $deletedPartitions++;
                    }
                }
            }
        }

        $this->info("Kész - {$deletedPartitions} napi partíció törölve (megőrzési idő: {$retentionDays} nap).");

        return self::SUCCESS;
    }

    /**
     * Egy "audits/year=2026/month=09/day=01" alakú útvonal utolsó
     * szegmenséből ("day=01") kinyeri az értéket ("01") - null-t ad vissza,
     * ha a szegmens nem a várt "prefix=" formátumú (védekezés esetleges,
     * nem a flush parancs által létrehozott elemek ellen).
     */
    private function extractSegmentValue(string $path, string $prefix): ?string
    {
        $segment = basename($path);

        if (! str_starts_with($segment, "{$prefix}=")) {
            return null;
        }

        return substr($segment, strlen($prefix) + 1);
    }
}
