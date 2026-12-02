<?php

namespace Tests\Feature;

use App\Models\DynamoPaymentRecord;
use App\Models\User;
use App\Services\PaymentRecordService;
use App\Services\TransactionAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TransactionAnalyticsService::scanAll() korábban egy teljes táblás Scan
 * volt, most a day_bucket GSI-n keresztül naptári naponkénti Query (lásd a
 * metódus docblockja) - ez a teszt ezt a viselkedést fedi le közvetlenül
 * (korábban egyáltalán nem volt rá közvetlen teszt, csak közvetett, a napi
 * statisztikán keresztül).
 */
class TransactionAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    private TransactionAnalyticsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TransactionAnalyticsService::class);
    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    public function test_scan_all_returns_payments_within_the_window(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 5000,
            'currency' => 'huf',
        ]);

        $items = $this->service->scanAll(
            Carbon::parse('2026-09-10 00:00:00'),
            Carbon::parse('2026-09-10 23:59:59'),
            currency: null,
        );

        $this->assertCount(1, $items);
        $this->assertSame('succeeded', $items[0]['status']);
        $this->assertSame('huf', $items[0]['currency']);
        $this->assertSame(5000, $items[0]['amount']);
    }

    public function test_scan_all_excludes_payments_outside_the_window(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 5000,
            'currency' => 'huf',
        ]);

        $items = $this->service->scanAll(
            Carbon::parse('2026-09-11 00:00:00'),
            Carbon::parse('2026-09-11 23:59:59'),
            currency: null,
        );

        $this->assertCount(0, $items);
    }

    public function test_scan_all_filters_by_currency(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 5000,
            'currency' => 'huf',
        ]);
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 1000,
            'currency' => 'eur',
        ]);

        $items = $this->service->scanAll(
            Carbon::parse('2026-09-10 00:00:00'),
            Carbon::parse('2026-09-10 23:59:59'),
            currency: 'eur',
        );

        $this->assertCount(1, $items);
        $this->assertSame('eur', $items[0]['currency']);
    }

    /**
     * A day_bucket GSI naptári naponként particionál - egy több napot átfogó
     * időablaknak több nap Query-jét kell összefésülnie (lásd
     * App\Support\DynamoDayBuckets), ez a teszt épp ezt az összefésülést
     * ellenőrzi.
     */
    public function test_scan_all_aggregates_across_multiple_day_buckets(): void
    {
        $user = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-09-10 23:30:00'));
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 1000,
            'currency' => 'huf',
        ]);

        $this->travelTo(Carbon::parse('2026-09-11 00:30:00'));
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, PaymentRecordService::STATUS_SUCCEEDED, [
            'amount' => 2000,
            'currency' => 'huf',
        ]);

        $items = $this->service->scanAll(
            Carbon::parse('2026-09-10 00:00:00'),
            Carbon::parse('2026-09-11 23:59:59'),
            currency: null,
        );

        $this->assertCount(2, $items);
        $this->assertEqualsCanonicalizing([1000, 2000], array_column($items, 'amount'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function logPayment(User $user, string $status, array $data = ['amount' => 5000, 'currency' => 'huf']): void
    {
        app(PaymentRecordService::class)->log($user->id, PaymentRecordService::TYPE_ONE_TIME, $status, $data);
    }

    /**
     * Email nélkül minden nap egy külön DynamoDB Query - egy évnél hosszabb ablakot nem
     * kérdezünk le, és ezt a válasz jelzi.
     */
    public function test_query_cuts_a_window_longer_than_the_maximum_and_flags_it(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $result = $this->service->query(5, 'year', $user->email, null);

        $this->assertTrue($result['window_clamped']);
        $this->assertSame('2025-09-19 10:00:00', $result['from']->toDateTimeString());
    }

    public function test_query_keeps_a_window_within_the_maximum(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $result = $this->service->query(30, 'day', $user->email, null);

        $this->assertFalse($result['window_clamped']);
        $this->assertSame('2026-08-21 10:00:00', $result['from']->toDateTimeString());
    }

    /**
     * Egy képtelenül nagy URL-paraméter se okozzon dátum-túlcsordulást.
     */
    public function test_window_start_survives_an_absurd_amount(): void
    {
        [$from, $clamped] = TransactionAnalyticsService::windowStart(Carbon::parse('2026-09-20 10:00:00'), 'year', PHP_INT_MAX, 366);

        $this->assertTrue($clamped);
        $this->assertSame('2025-09-19 10:00:00', $from->toDateTimeString());
    }

    public function test_query_for_an_unknown_user_reports_that_the_user_was_not_found(): void
    {
        $result = $this->service->query(1, 'day', 'nincs-ilyen@example.com', null);

        $this->assertTrue($result['user_not_found']);
        $this->assertSame([], $result['items']);
        $this->assertSame([], $result['chart']['labels']);
    }

    public function test_query_for_a_user_returns_only_that_users_payments_within_the_window(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-01 12:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 1000, 'currency' => 'huf']);
        $this->travelTo(Carbon::parse('2026-09-10 10:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 2000, 'currency' => 'huf']);
        $this->logPayment($otherUser, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 3000, 'currency' => 'huf']);
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        $result = $this->service->query(1, 'day', $user->email, null);

        $this->assertFalse($result['user_not_found']);
        $this->assertSame([2000], array_column($result['items'], 'amount'));
        $this->assertSame([$user->id], array_column($result['items'], 'user_id'));
    }

    public function test_query_for_a_user_filters_by_currency_case_insensitively(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 10:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 2000, 'currency' => 'huf']);
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 990, 'currency' => 'eur']);
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        $result = $this->service->query(1, 'day', $user->email, 'EUR');

        $this->assertSame([990], array_column($result['items'], 'amount'));
    }

    /**
     * A forgalomba csak a sikeres fizetések számítanak; a státuszok darabszáma
     * mindent tartalmaz.
     */
    public function test_query_counts_statuses_and_sums_the_succeeded_volume_per_currency(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 10:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 5000, 'currency' => 'huf']);
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 3000, 'currency' => 'huf']);
        $this->logPayment($user, PaymentRecordService::STATUS_FAILED, ['amount' => 1000, 'currency' => 'huf']);
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED, ['amount' => 990, 'currency' => 'eur']);
        $this->logPayment($user, PaymentRecordService::STATUS_PENDING, ['amount' => 700, 'currency' => 'eur']);
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        $result = $this->service->query(1, 'day', null, null);

        $this->assertEqualsCanonicalizing(['succeeded' => 3, 'failed' => 1, 'pending' => 1], $result['status_counts']);
        $this->assertEqualsCanonicalizing(['HUF' => 8000, 'EUR' => 990], $result['volume_by_currency']);
        $this->assertSame(5, $result['total_scanned']);
        $this->assertFalse($result['truncated']);
    }

    /**
     * Egy napos ablak 40 db 36 perces (2160 mp-es) vödörre oszlik - a két
     * végpont miatt 41 címke. Minden fizetés pontosan egy vödörbe és a
     * státusza szerinti sorozatba kerül.
     */
    public function test_query_puts_each_payment_into_its_time_bucket_on_the_chart(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-09 13:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED);
        $this->travelTo(Carbon::parse('2026-09-10 10:00:00'));
        $this->logPayment($user, PaymentRecordService::STATUS_SUCCEEDED);
        $this->logPayment($user, PaymentRecordService::STATUS_FAILED);
        $this->logPayment($user, PaymentRecordService::STATUS_PENDING);
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        $chart = $this->service->query(1, 'day', null, null)['chart'];

        $this->assertCount(41, $chart['labels']);
        $this->assertSame('09.09 12:00', $chart['labels'][0]);
        $this->assertSame('09.09 12:36', $chart['labels'][1]);
        $this->assertSame(1, $chart['succeeded'][1]);
        $this->assertSame(1, $chart['succeeded'][36]);
        $this->assertSame(1, $chart['failed'][36]);
        $this->assertSame(1, $chart['other'][36]);
        $this->assertSame([2, 1, 1], [array_sum($chart['succeeded']), array_sum($chart['failed']), array_sum($chart['other'])]);
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function chartLabelFormats(): array
    {
        return [
            'one hour: minute precision' => [1, 'hour', '09.10 11:00'],
            'ten weeks: day precision' => [10, 'week', '2026.07.02'],
            // Az ablak legfeljebb TransactionAnalyticsService::MAX_WINDOW_DAYS (366) nap.
            'one year: month precision' => [1, 'year', '2025.09'],
        ];
    }

    /**
     * A user szerinti lekérdezés egyetlen DynamoDB Query, így a hosszú
     * időtávok sem futtatnak naponkénti lekérdezést.
     */
    #[DataProvider('chartLabelFormats')]
    public function test_the_chart_label_precision_follows_the_length_of_the_window(int $amount, string $unit, string $expectedFirstLabel): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00'));

        $chart = $this->service->query($amount, $unit, $user->email, null)['chart'];

        $this->assertSame($expectedFirstLabel, $chart['labels'][0]);
    }
}
