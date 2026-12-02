<?php

namespace Tests\Feature\AuditLog;

use App\Jobs\RecordHybridAuditLogJob;
use App\Mail\OpsDailyDigest;
use App\Services\InvoiceReconciliationService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Az audit S3-puffer (Redis lista) hosszának figyelése: riasztás a flush után,
 * és a hossz az üzemeltetési napi összefoglalóban.
 */
class AuditS3BufferMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Redis::del(RecordHybridAuditLogJob::S3_BUFFER_KEY);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Redis::del(RecordHybridAuditLogJob::S3_BUFFER_KEY);

        parent::tearDown();
    }

    private function bufferEntries(int $count): void
    {
        $entry = json_encode(['created_at' => now()->toIso8601String(), 'event' => 'x']);
        Redis::rpush(RecordHybridAuditLogJob::S3_BUFFER_KEY, ...array_fill(0, $count, $entry));
    }

    private function failingS3Disk(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturn(false);
        Storage::set('s3_audits', $disk);
    }

    public function test_a_flush_that_keeps_failing_reports_an_oversized_buffer_once_per_hour(): void
    {
        Exceptions::fake();
        config(['audit.s3_buffer_alert_length' => 3]);
        $this->bufferEntries(5);
        $this->failingS3Disk();

        foreach ([1, 2] as $run) {
            try {
                Artisan::call('audit-logs:flush-s3');
            } catch (RuntimeException) {
                // A kiírás hibája továbbra is átjön, a puffer hossza ettől még jelezve van.
            }
        }

        $this->assertSame(5, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'audit.s3_buffer_alert_length') && str_contains($e->getMessage(), '5 elemet'));
    }

    public function test_the_alert_can_be_reported_again_after_the_hour_has_passed(): void
    {
        Exceptions::fake();
        config(['audit.s3_buffer_alert_length' => 3]);
        $this->bufferEntries(5);
        $this->failingS3Disk();

        try {
            Artisan::call('audit-logs:flush-s3');
        } catch (RuntimeException) {
        }
        $this->travel(61)->minutes();
        try {
            Artisan::call('audit-logs:flush-s3');
        } catch (RuntimeException) {
        }

        Exceptions::assertReportedCount(2);
    }

    public function test_a_healthy_flush_that_empties_the_buffer_reports_nothing(): void
    {
        Exceptions::fake();
        Storage::fake('s3_audits');
        config(['audit.s3_buffer_alert_length' => 3]);
        $this->bufferEntries(5);

        Artisan::call('audit-logs:flush-s3');

        $this->assertSame(0, Redis::llen(RecordHybridAuditLogJob::S3_BUFFER_KEY));
        Exceptions::assertNothingReported();
    }

    public function test_a_buffer_below_the_threshold_or_a_zero_threshold_reports_nothing(): void
    {
        Exceptions::fake();
        $this->failingS3Disk();
        $this->bufferEntries(5);

        foreach ([10, 0] as $threshold) {
            config(['audit.s3_buffer_alert_length' => $threshold]);
            try {
                Artisan::call('audit-logs:flush-s3');
            } catch (RuntimeException) {
            }
        }

        Exceptions::assertNothingReported();
    }

    public function test_the_ops_digest_shows_the_current_buffer_length(): void
    {
        config()->set('mail.error_addresses', ['ops@example.com']);
        $this->partialMock(InvoiceReconciliationService::class, fn ($mock) => $mock->shouldReceive('reconcile')->andReturn([]));
        Mail::fake();
        $this->bufferEntries(7);

        $this->artisan('ops:daily-digest')->assertSuccessful();

        Mail::assertQueued(OpsDailyDigest::class, fn (OpsDailyDigest $mail): bool => $mail->stats['audit_s3_buffer_length'] === 7
            && str_contains(strip_tags($mail->render()), trim(Str::before(str_replace('**', '', __('mail-notifications.ops_daily_digest.audit_s3_buffer_label')), '('))));
    }
}
