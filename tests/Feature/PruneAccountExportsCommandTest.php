<?php

namespace Tests\Feature;

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneAccountExportsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3_exports');
    }

    private function export(AccountExportStatus $status, ?string $region, ?\DateTimeInterface $expiresAt = null, ?\DateTimeInterface $updatedAt = null): AccountExport
    {
        $user = User::factory()->create();
        $path = "account-exports/{$user->id}/file.json";
        Storage::disk('s3_exports')->put($path, '{}');

        $export = AccountExport::create([
            'user_id' => $user->id,
            'status' => $status,
            'region_code' => $region,
            'path' => $path,
            'size_bytes' => 2,
            'requested_at' => now()->subDays(10),
            'completed_at' => now()->subDays(9),
            'expires_at' => $expiresAt,
        ]);

        if ($updatedAt !== null) {
            AccountExport::whereKey($user->id)->update(['updated_at' => $updatedAt]);
        }

        return $export;
    }

    public function test_it_deletes_the_expired_file_and_row_but_keeps_the_valid_ones(): void
    {
        $expired = $this->export(AccountExportStatus::Ready, null, now()->subMinute());
        $valid = $this->export(AccountExportStatus::Ready, null, now()->addDay());
        $pending = $this->export(AccountExportStatus::Pending, null);

        $this->artisan('account-exports:prune')->assertSuccessful();

        $this->assertDatabaseMissing('account_exports', ['user_id' => $expired->user_id]);
        Storage::disk('s3_exports')->assertMissing($expired->path);
        $this->assertDatabaseHas('account_exports', ['user_id' => $valid->user_id]);
        Storage::disk('s3_exports')->assertExists($valid->path);
        $this->assertDatabaseHas('account_exports', ['user_id' => $pending->user_id]);
    }

    public function test_it_removes_old_failed_rows_only_after_the_retention_period(): void
    {
        $old = $this->export(AccountExportStatus::Failed, null, null, now()->subDays(8));
        $recent = $this->export(AccountExportStatus::Failed, null, null, now()->subDay());

        $this->artisan('account-exports:prune')->assertSuccessful();

        $this->assertDatabaseMissing('account_exports', ['user_id' => $old->user_id]);
        $this->assertDatabaseHas('account_exports', ['user_id' => $recent->user_id]);
    }

    public function test_it_only_prunes_the_rows_of_its_own_region(): void
    {
        config(['region-guard.region' => 'EU', 'region-guard.primary_region' => 'US']);
        $own = $this->export(AccountExportStatus::Ready, 'EU', now()->subMinute());
        $other = $this->export(AccountExportStatus::Ready, 'US', now()->subMinute());
        $legacy = $this->export(AccountExportStatus::Ready, null, now()->subMinute());

        $this->artisan('account-exports:prune')->assertSuccessful();

        $this->assertDatabaseMissing('account_exports', ['user_id' => $own->user_id]);
        Storage::disk('s3_exports')->assertMissing($own->path);
        // Másik régió és (nem primary régióból nézve) a régió nélküli sor érintetlen.
        $this->assertDatabaseHas('account_exports', ['user_id' => $other->user_id]);
        Storage::disk('s3_exports')->assertExists($other->path);
        $this->assertDatabaseHas('account_exports', ['user_id' => $legacy->user_id]);
    }

    public function test_the_primary_region_also_prunes_rows_without_a_region(): void
    {
        config(['region-guard.region' => 'EU', 'region-guard.primary_region' => 'EU']);
        $legacy = $this->export(AccountExportStatus::Ready, null, now()->subMinute());

        $this->artisan('account-exports:prune')->assertSuccessful();

        $this->assertDatabaseMissing('account_exports', ['user_id' => $legacy->user_id]);
    }

    public function test_it_is_scheduled_daily_on_one_server(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'account-exports:prune'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
