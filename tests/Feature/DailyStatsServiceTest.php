<?php

namespace Tests\Feature;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\DailyStat;
use App\Models\DynamoAuditLog;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\DailyDigestService;
use App\Services\DailyStatsService;
use App\Services\MatchesService;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DailyStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    private DailyStatsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(DailyStatsService::class);
    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoAuditLog::all()->each(fn (DynamoAuditLog $log) => $log->delete());
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    public function test_collect_for_date_aggregates_all_metrics(): void
    {
        $targetDate = Carbon::parse('2026-09-10');

        // A mellékszereplők (match-elő felek, fizetők, törlendő user) a
        // célnap ELŐTT jönnek létre - a regisztráció-számlálónak KIZÁRÓLAG
        // a lent, a célnapon létrehozott usert szabad számolnia, nem ezeket.
        $this->travelTo($targetDate->copy()->subDay());

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $toDelete = User::factory()->create();
        $payerHuf = User::factory()->create();
        $payerEur = User::factory()->create();

        $this->travelTo($targetDate->copy()->setTime(10, 0));

        // Az egyetlen regisztráció, aminek a célnapon kell számítania.
        User::factory()->create();

        // Fiók-törlés: deleted_at = now() (a célnapra esik).
        $toDelete->delete();

        // Match: két fél, egy match, két fizikai Dynamo-sor.
        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        // Bejelentkezés: két esemény, két különböző user.
        $this->createLoginAuditLog($userA->id);
        $this->createLoginAuditLog($userB->id);

        // Fizetés: HUF sikeres + HUF sikertelen (nem számít bele a volume-ba),
        // EUR sikeres.
        app(PaymentRecordService::class)->log($payerHuf->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 5000,
            'currency' => 'huf',
        ]);
        app(PaymentRecordService::class)->log($payerHuf->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_FAILED, [
            'amount' => 5000,
            'currency' => 'huf',
        ]);
        app(PaymentRecordService::class)->log($payerEur->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 1000,
            'currency' => 'eur',
        ]);

        $stat = $this->service->collectForDate($targetDate);

        $this->assertSame(1, $stat->new_registrations);
        $this->assertSame(1, $stat->account_deletions);
        $this->assertSame(1, $stat->matches_count);
        $this->assertSame(2, $stat->login_count);
        $this->assertSame(2, $stat->unique_login_users);
        $this->assertSame(['count' => 1, 'unique_users' => 1, 'volume' => 5000], $stat->payments_by_currency['HUF']);
        $this->assertSame(['count' => 1, 'unique_users' => 1, 'volume' => 1000], $stat->payments_by_currency['EUR']);
    }

    /**
     * A `date` unique kulcs miatt egy nap újrafuttatása felülírja a régi
     * sort, nem hoz létre másikat.
     */
    public function test_collect_for_date_is_idempotent(): void
    {
        $targetDate = Carbon::parse('2026-09-11');
        $this->travelTo($targetDate->copy()->setTime(9, 0));

        User::factory()->create(['created_at' => now()]);
        $this->service->collectForDate($targetDate);

        User::factory()->create(['created_at' => now()]);
        $stat = $this->service->collectForDate($targetDate);

        $this->assertSame(1, DailyStat::count());
        $this->assertSame(2, $stat->new_registrations);
    }

    /**
     * A "dátumtól-dátumig" összesítő a teljes, MÚLTBELI napokat a
     * daily_stats táblából olvassa (nem Scan-nel), a mai napra eső
     * részt pedig élőben számolja hozzá - lásd DailyStatsService::
     * summarizeCalendarRange() docblockja.
     */
    public function test_summarize_date_range_combines_stored_days_with_live_today(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 14:00:00'));

        $this->createDailyStat('2026-09-18', [
            'new_registrations' => 3,
            'login_count' => 10,
            'unique_login_users' => 8,
            'matches_count' => 1,
            'payments_by_currency' => ['HUF' => ['count' => 2, 'unique_users' => 2, 'volume' => 1000]],
        ]);
        $this->createDailyStat('2026-09-19', [
            'new_registrations' => 2,
            'login_count' => 5,
            'unique_login_users' => 4,
            'matches_count' => 2,
            'account_deletions' => 1,
            'payments_by_currency' => ['HUF' => ['count' => 1, 'unique_users' => 1, 'volume' => 500]],
        ]);

        // A mai nap (2026-09-20) még nincs elmentve - ennek a résznek
        // élőben, a friss regisztrációból kell adódnia.
        User::factory()->create();

        $summary = $this->service->summarizeDateRange(Carbon::parse('2026-09-18'), Carbon::parse('2026-09-20'));

        $this->assertSame(3 + 2 + 1, $summary['new_registrations']);
        $this->assertSame(10 + 5, $summary['login_count']);
        $this->assertSame(1, $summary['account_deletions']);
        $this->assertSame(1 + 2, $summary['matches_count']);
        $this->assertSame(['count' => 3, 'unique_users' => 3, 'volume' => 1500], $summary['payments_by_currency']['HUF']);
    }

    public function test_summarize_date_range_excludes_stored_rows_outside_the_window(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $this->createDailyStat('2026-09-15', ['new_registrations' => 99]);
        $this->createDailyStat('2026-09-19', ['new_registrations' => 4]);

        $summary = $this->service->summarizeDateRange(Carbon::parse('2026-09-18'), Carbon::parse('2026-09-20'));

        $this->assertSame(4, $summary['new_registrations']);
    }

    /**
     * Ha az időszak vége a tegnapnál korábbi (pl. egy lezárt hónap), a
     * tárolt sorokat NEM szabad a tegnapig beolvasni - különben a hónap
     * utáni napok is belekerülnének az összegbe.
     */
    public function test_summarize_date_range_ending_in_the_past_excludes_later_stored_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $this->createDailyStat('2026-09-07', ['new_registrations' => 50]);
        $this->createDailyStat('2026-09-10', ['new_registrations' => 3]);
        $this->createDailyStat('2026-09-16', ['new_registrations' => 4]);
        $this->createDailyStat('2026-09-19', ['new_registrations' => 99]);

        $summary = $this->service->summarizeDateRange(Carbon::parse('2026-09-08'), Carbon::parse('2026-09-16'));

        $this->assertSame(3 + 4, $summary['new_registrations']);
    }

    public function test_payments_by_currency_for_a_past_range_come_from_the_stored_days_only(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 10:00:00'));

        $this->createDailyStat('2026-08-31', ['payments_by_currency' => ['HUF' => ['count' => 9, 'unique_users' => 9, 'volume' => 999999]]]);
        $this->createDailyStat('2026-09-01', ['payments_by_currency' => ['HUF' => ['count' => 2, 'unique_users' => 2, 'volume' => 1000]]]);
        $this->createDailyStat('2026-09-30', [
            'payments_by_currency' => [
                'HUF' => ['count' => 1, 'unique_users' => 1, 'volume' => 500],
                'EUR' => ['count' => 1, 'unique_users' => 1, 'volume' => 2000],
            ],
        ]);
        $this->createDailyStat('2026-10-02', ['payments_by_currency' => ['EUR' => ['count' => 9, 'unique_users' => 9, 'volume' => 999999]]]);

        $payments = $this->service->paymentsByCurrencyForDateRange(Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

        $this->assertSame(3, $payments['HUF']['count']);
        $this->assertSame(1500, $payments['HUF']['volume']);
        $this->assertSame(2000, $payments['EUR']['volume']);
    }

    public function test_payments_by_currency_for_the_current_month_add_todays_live_payments(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 10:00:00'));

        $this->createDailyStat('2026-10-14', ['payments_by_currency' => ['HUF' => ['count' => 1, 'unique_users' => 1, 'volume' => 700]]]);

        app(PaymentRecordService::class)->log(User::factory()->create()->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 300,
            'currency' => 'huf',
        ]);

        $payments = $this->service->paymentsByCurrencyForDateRange(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));

        $this->assertSame(2, $payments['HUF']['count']);
        $this->assertSame(1000, $payments['HUF']['volume']);
    }

    /**
     * perc/óra egységnél MINDIG a tárolt táblát megkerülve, tisztán
     * élőben kell számolni - egy (rendes körülmények között sosem
     * létező) mai napra szóló tárolt sor duplázná az eredményt, ha a
     * kód véletlenül azt is figyelembe venné.
     */
    public function test_summarize_relative_with_hour_unit_ignores_stored_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $this->createDailyStat('2026-09-20', ['new_registrations' => 999]);

        User::factory()->create();

        $summary = $this->service->summarizeRelative(2, 'hour');

        $this->assertSame(1, $summary['new_registrations']);
    }

    /**
     * Egy több napra visszanyúló óra-ablak a köztes teljes napokat a tárolt sorokból veszi
     * (korábban az egész ablak élőben futott, a 30 napos audit-TTL-en túl hiányosan), az
     * ablak eleji töredéknapot és a mai napot élőben számolja.
     */
    public function test_summarize_relative_with_hour_unit_uses_stored_rows_for_the_full_days(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));
        $this->createDailyStat('2026-09-17', ['new_registrations' => 999]);
        $this->createDailyStat('2026-09-18', ['new_registrations' => 5]);
        $this->createDailyStat('2026-09-19', ['new_registrations' => 7]);
        User::factory()->create(['created_at' => '2026-09-17 10:00:00']);
        User::factory()->create(['created_at' => '2026-09-17 19:00:00']);
        User::factory()->create(['created_at' => '2026-09-18 12:00:00']);
        User::factory()->create(['created_at' => '2026-09-20 09:00:00']);

        $summary = $this->service->summarizeRelative(64, 'hour');

        // 09-17 18:00-tól: a töredéknap élő (1), 09-18 és 09-19 tárolt (5 + 7), ma élő (1).
        $this->assertSame(1 + 5 + 7 + 1, $summary['new_registrations']);
    }

    public function test_summarize_relative_with_day_unit_combines_stored_and_live(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $this->createDailyStat('2026-09-19', ['new_registrations' => 5]);

        User::factory()->create();

        $summary = $this->service->summarizeRelative(2, 'day');

        $this->assertSame(5 + 1, $summary['new_registrations']);
    }

    private function createDailyStat(string $date, array $overrides = []): DailyStat
    {
        return DailyStat::create(array_merge([
            'date' => $date,
            'new_registrations' => 0,
            'login_count' => 0,
            'unique_login_users' => 0,
            'matches_count' => 0,
            'account_deletions' => 0,
            'payments_by_currency' => [],
        ], $overrides));
    }

    /**
     * A napi GSI-kulcs shardolt (lásd DynamoAuditLog::dayShard()) - a
     * számlálásnak minden shardot le kell kérdeznie, nem csak egyet.
     */
    public function test_login_count_covers_every_day_shard(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 10:00'));
        $auditIdsByShard = [];

        for ($i = 0; count($auditIdsByShard) < 3; $i++) {
            $auditIdsByShard[DynamoAuditLog::dayShard(now(), "audit-{$i}")] ??= "audit-{$i}";
        }

        foreach (array_values($auditIdsByShard) as $index => $auditId) {
            $this->createLoginAuditLog($index + 1, $auditId);
        }

        [$total, $uniqueUsers] = app(DailyDigestService::class)->countLogins(now()->startOfDay(), now()->endOfDay());

        $this->assertSame(3, $total);
        $this->assertSame(3, $uniqueUsers);
    }

    /**
     * A sort_key ezredmásodperces (lásd RecordHybridAuditLogJob), a régebbi
     * bejegyzéseké másodperces - a nap első és utolsó másodpercének
     * bejelentkezései mindkét formátumban beleszámítanak, a következő nap
     * első ezredmásodperce már nem.
     */
    public function test_login_count_covers_the_whole_day_in_both_sort_key_formats(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 12:00'));
        $dayStart = now()->startOfDay();
        $dayEnd = now()->endOfDay();
        foreach ([1 => $dayStart, 2 => $dayEnd->copy()->subMilliseconds(99), 3 => $dayEnd->copy()->addMicrosecond()] as $userId => $loggedInAt) {
            (new RecordHybridAuditLogJob(User::class, (string) $userId, 'login', $userId, null, [], [], $loggedInAt->toRfc3339String(true)))->handle();
        }
        $this->travelTo($dayEnd->copy()->startOfSecond());
        $this->createLoginAuditLog(4);

        [$total] = app(DailyDigestService::class)->countLogins($dayStart, $dayEnd);

        $this->assertSame(3, $total);
    }

    private function createLoginAuditLog(int $userId, ?string $auditId = null): void
    {
        $auditId ??= uniqid('audit-', true);

        DynamoAuditLog::create([
            'auditable_key' => User::class.'#'.$userId,
            'sort_key' => now()->toIso8601String().'#'.$auditId,
            'audit_id' => $auditId,
            'auditable_type' => User::class,
            'auditable_id' => (string) $userId,
            'event' => 'login',
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'created_at' => now()->toIso8601String(),
            'day_shard' => DynamoAuditLog::dayShard(now(), $auditId),
            'ttl' => now()->addDays(30)->timestamp,
        ]);
    }
}
