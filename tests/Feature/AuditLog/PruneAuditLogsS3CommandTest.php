<?php

namespace Tests\Feature\AuditLog;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PruneAuditLogsS3CommandTest extends TestCase
{
    public function test_deletes_only_the_daily_partitions_older_than_the_retention(): void
    {
        Storage::fake('s3_audits');
        $this->travelTo('2026-10-10 12:00:00');
        config(['audit.s3_retention_days' => '7']);
        Storage::disk('s3_audits')->put('audits/year=2026/month=10/day=02/batch.jsonl', '{}');
        Storage::disk('s3_audits')->put('audits/year=2026/month=10/day=03/batch.jsonl', '{}');
        Storage::disk('s3_audits')->put('audits/year=2026/month=10/day=10/batch.jsonl', '{}');

        $this->artisan('audit-logs:prune-s3')->assertSuccessful();

        Storage::disk('s3_audits')->assertMissing('audits/year=2026/month=10/day=02/batch.jsonl');
        Storage::disk('s3_audits')->assertExists('audits/year=2026/month=10/day=03/batch.jsonl');
        Storage::disk('s3_audits')->assertExists('audits/year=2026/month=10/day=10/batch.jsonl');
    }

    /**
     * Az infra "0"-t (booker-infra), illetve üres stringet (booker-commands,
     * .env.example) ad át "nincs beállítva" jelentéssel - egyik sem
     * jelenthet 0 napos megőrzést.
     */
    #[DataProvider('disabledRetentionValues')]
    public function test_does_not_delete_anything_when_the_retention_is_not_set(?string $retentionDays): void
    {
        Storage::fake('s3_audits');
        $this->travelTo('2026-10-10 12:00:00');
        config(['audit.s3_retention_days' => $retentionDays]);
        Storage::disk('s3_audits')->put('audits/year=2026/month=10/day=09/batch.jsonl', '{}');

        $this->artisan('audit-logs:prune-s3')->assertSuccessful();

        Storage::disk('s3_audits')->assertExists('audits/year=2026/month=10/day=09/batch.jsonl');
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function disabledRetentionValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'zero' => ['0'],
        ];
    }
}
