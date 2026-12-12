<?php

namespace Tests\Feature;

use App\Jobs\RunMonitorCheckJob;
use App\Models\AlertChannel;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorAudit;
use App\Models\MonitorCheck;
use App\Models\MonitorCheckResult;
use App\Models\MonitorGroup;
use App\Models\MonitorIncident;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\ReportShare;
use App\Models\SignupAttribution;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountExportService;
use App\Services\AccountResidualDataService;
use App\Services\MonitoringAccountData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A fióktörlés a users sort anonimizálja (nem törli fizikailag), ezért az adatbázis cascade-je nem fut:
 * a monitoring-adatokat kifejezetten kell törölni, különben a törölt fiók monitorjai tovább futnának és riasztanának.
 */
class MonitoringAccountDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('hu');
        Queue::fake();
    }

    /**
     * @return array{0: User, 1: Monitor}
     */
    private function userWithMonitoringData(): array
    {
        $user = User::factory()->create();
        $group = MonitorGroup::factory()->for($user)->create();
        $monitor = Monitor::factory()->for($user)->create(['name' => 'Webshop']);
        $monitor->forceFill(['monitor_group_id' => $group->id])->save();
        $trashed = Monitor::factory()->for($user)->create();
        $trashed->delete();
        MonitorCheck::factory()->for($monitor)->create();
        MaintenanceWindow::factory()->create(['user_id' => $user->id, 'monitor_id' => null]);
        MaintenanceWindow::factory()->forMonitor($monitor)->create();
        MonitorCheckResult::factory()->for($monitor)->create();
        MonitorIncident::factory()->for($monitor)->create();
        MonitorAudit::factory()->for($monitor)->create();
        $channel = AlertChannel::factory()->slack()->for($user)->create(['name' => 'Ops']);
        $monitor->alertChannels()->attach($channel);
        $page = StatusPage::factory()->for($user)->create();
        $page->monitors()->attach($monitor, ['sort_order' => 1]);
        ReportShare::issue($user, $group);
        ReferralCode::query()->create(['user_id' => $user->id, 'code' => Str::lower(Str::random(8)), 'owner_ip_hash' => str_repeat('a', 64), 'owner_device_hash' => str_repeat('b', 64)]);
        SignupAttribution::factory()->create(['user_id' => $user->id]);

        return [$user, $monitor];
    }

    public function test_deleting_the_account_removes_every_monitoring_row_including_soft_deleted_monitors(): void
    {
        [$user] = $this->userWithMonitoringData();

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        foreach (['monitors', 'maintenance_windows', 'monitor_groups', 'alert_channels', 'status_pages', 'report_shares', 'referral_codes', 'signup_attributions'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
        foreach (['monitor_checks', 'monitor_check_results', 'monitor_incidents', 'monitor_audits', 'monitor_alert_channel', 'status_page_monitor'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' cascade nélkül árván maradt');
        }
    }

    public function test_a_deleted_account_has_nothing_left_to_check_or_alert_on(): void
    {
        [$user] = $this->userWithMonitoringData();
        Monitor::query()->where('user_id', $user->id)->update(['next_check_at' => now()->subMinute()]);

        app(AccountDeletionService::class)->deleteAccount($user);
        $this->artisan('monitors:dispatch-due')->expectsOutput('0 ellenőrzés kiküldve.')->assertSuccessful();

        Queue::assertNotPushed(RunMonitorCheckJob::class);
    }

    public function test_other_users_data_is_untouched(): void
    {
        [$user] = $this->userWithMonitoringData();
        [$other] = $this->userWithMonitoringData();

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSame(2, Monitor::withTrashed()->where('user_id', $other->id)->count());
        $this->assertSame(1, AlertChannel::query()->where('user_id', $other->id)->count());
        $this->assertSame(1, StatusPage::query()->where('user_id', $other->id)->count());
        $this->assertSame(1, ReportShare::query()->where('user_id', $other->id)->count());
    }

    public function test_the_referral_rows_stay_for_the_accounting_but_lose_the_invitees_hashes(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create();
        $referral = Referral::query()->create([
            'referrer_id' => $referrer->id, 'referred_user_id' => $referred->id,
            'referred_ip_hash' => str_repeat('c', 64), 'referred_device_hash' => str_repeat('d', 64),
            'reward_amount' => 3990, 'reward_currency' => 'HUF', 'rewarded_at' => now(),
        ]);

        app(AccountDeletionService::class)->deleteAccount($referred);

        $row = $referral->fresh();
        $this->assertNotNull($row);
        $this->assertNull($row->referred_ip_hash);
        $this->assertNull($row->referred_device_hash);
        $this->assertSame(3990, $row->reward_amount);
    }

    public function test_the_export_lists_the_monitoring_data_without_secrets(): void
    {
        [$user] = $this->userWithMonitoringData();
        StatusPage::factory()->passwordProtected('titkos-jelszo')->for($user)->create(['title' => 'Védett oldal']);

        $stream = fopen('php://temp', 'w+b');
        app(AccountExportService::class)->writeTo($user, $stream);
        rewind($stream);
        $raw = (string) stream_get_contents($stream);
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Webshop', $data['monitorok'][0]['nev']);
        $this->assertCount(1, $data['monitorok'], 'A soft-delete-elt (már törölt) monitor nem szerepel az exportban.');
        $this->assertSame('Ops', $data['riasztasi_csatornak'][0]['nev']);
        $this->assertCount(1, $data['ugyfelcsoportok']);
        $this->assertCount(2, $data['karbantartasi_ablakok']);
        $this->assertCount(1, $data['riport_megosztasok']);
        $this->assertContains(true, array_column($data['statuszoldalak'], 'jelszavas'));
        $this->assertStringNotContainsString('titkos-jelszo', $raw);
        $this->assertStringNotContainsString('hooks.slack.com', $raw);
    }

    public function test_the_residual_check_reports_the_monitoring_rows_as_gone_after_deletion_and_as_left_before(): void
    {
        [$user] = $this->userWithMonitoringData();
        $service = app(AccountResidualDataService::class);
        $storeLabel = __('admin.deleted_data.store.monitoring');
        $find = fn (array $rows) => collect($rows)->firstWhere('store', $storeLabel);

        $this->assertFalse($find($service->inspect($user->id))['ok']);

        app(AccountDeletionService::class)->deleteAccount($user);

        $row = $find($service->inspect($user->id));
        $this->assertTrue($row['ok']);
        $this->assertSame(0, $row['count']);
    }

    public function test_the_remaining_counts_cover_every_monitoring_table(): void
    {
        [$user] = $this->userWithMonitoringData();

        $counts = app(MonitoringAccountData::class)->remainingCounts($user->id);

        $this->assertSame(['monitors' => 2, 'monitor_checks' => 1, 'maintenance_windows' => 2, 'monitor_groups' => 1, 'alert_channels' => 1, 'status_pages' => 1, 'report_shares' => 1, 'referral_codes' => 1, 'signup_attributions' => 1], $counts);
    }
}
