<?php

namespace Tests\Feature;

use App\Models\DailyStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDailyStatsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $response = $this->get(route('admin.daily-stats.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_non_admin_users_are_forbidden(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('admin.daily-stats.index'));

        $response->assertForbidden();
    }

    public function test_index_lists_saved_daily_stats_newest_first(): void
    {
        $admin = User::factory()->admin()->create();

        DailyStat::create([
            'date' => '2026-09-01',
            'new_registrations' => 3,
            'login_count' => 10,
            'unique_login_users' => 8,
            'matches_count' => 2,
            'account_deletions' => 0,
            'payments_by_currency' => ['HUF' => ['count' => 1, 'unique_users' => 1, 'volume' => 5000]],
        ]);
        DailyStat::create([
            'date' => '2026-09-02',
            'new_registrations' => 5,
            'login_count' => 20,
            'unique_login_users' => 15,
            'matches_count' => 4,
            'account_deletions' => 1,
            'payments_by_currency' => [],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index'));

        $response->assertOk();
        $response->assertViewIs('admin.daily-stats.index');

        // A breadcrumb/h1 az App\Support\AdminNav-on, tehát config/admin-nav.php
        // "logs" csoportjában szereplő bejegyzésen keresztül oldódik fel - ez
        // egyben azt is igazolja, hogy az odaírt új item nem tört el semmit.
        $response->assertSee(__('admin.nav.daily_stats'));

        $stats = $response->viewData('stats');
        $this->assertSame(['2026-09-02', '2026-09-01'], $stats->pluck('date')->all());
    }

    /**
     * A config/admin-nav.php "logs" csoportjába felvett új bejegyzés nem
     * törhet el a csoport-oldalt (admin.group.show) vagy a dashboardot.
     */
    public function test_the_new_nav_entry_does_not_break_the_group_page_or_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.group.show', 'logs'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_default_filter_is_relative_last_24_hours(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index'));

        $response->assertOk();
        $this->assertSame('relative', $response->viewData('mode'));
        $this->assertSame(24, $response->viewData('amount'));
        $this->assertSame('hour', $response->viewData('unit'));
    }

    public function test_relative_filter_computes_a_live_summary_for_the_given_window(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create();

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index', ['mode' => 'relative', 'amount' => 2, 'unit' => 'hour']));

        $response->assertOk();
        // Az admin + a fenti factory-user is az elmúlt 2 órán belül
        // regisztrált (a teszt maga is "most" fut).
        $this->assertSame(2, $response->viewData('summary')['new_registrations']);
    }

    /**
     * A korábban külön oldal (admin.daily-digest, App\Services\
     * DailyDigestService) most a "day" mód - lásd AdminDailyStatsController
     * docblockja. A summary-nek egyszerre kell tartalmaznia a relatív/
     * tartomány módokkal KÖZÖS mezőket (new_registrations stb., lásd
     * x-admin-payments-by-currency újrahasznosítása) ÉS a csak erre a
     * módra jellemző, egy-napos részletezést (payment_status_counts,
     * new_subscriptions, refund_*).
     */
    public function test_day_filter_computes_a_live_digest_for_the_given_date(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index', [
            'mode' => 'day',
            'date' => now()->subDay()->toDateString(),
        ]));

        $response->assertOk();
        $this->assertSame('day', $response->viewData('mode'));
        $summary = $response->viewData('summary');
        $this->assertSame(1, $summary['new_registrations']);
        $this->assertArrayHasKey('payment_status_counts', $summary);
        $this->assertArrayHasKey('new_subscriptions', $summary);
        $this->assertArrayHasKey('refund_count', $summary);
        $response->assertSee(__('admin.daily_stats.tab_day'));
    }

    public function test_day_filter_defaults_to_yesterday(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index', ['mode' => 'day']));

        $response->assertOk();
        $this->assertSame(now()->subDay()->toDateString(), $response->viewData('day'));
    }

    public function test_range_filter_sums_stored_days_in_the_window(): void
    {
        $admin = User::factory()->admin()->create();

        DailyStat::create([
            'date' => now()->subDays(2)->toDateString(),
            'new_registrations' => 7,
            'login_count' => 0,
            'unique_login_users' => 0,
            'matches_count' => 0,
            'account_deletions' => 0,
            'payments_by_currency' => [],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.daily-stats.index', [
            'mode' => 'range',
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->subDays(1)->toDateString(),
        ]));

        $response->assertOk();
        $this->assertSame('range', $response->viewData('mode'));
        $this->assertSame(7, $response->viewData('summary')['new_registrations']);
    }

    /**
     * Egy kézzel átírt, érvénytelen dátum korábban Carbon::parse() kivétellel 500-at adott.
     */
    public function test_an_invalid_date_falls_back_to_the_default_with_a_warning(): void
    {
        $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

        $response = $this->actingAs(User::factory()->admin()->create())->get('/admin/daily-stats?mode=day&date=abc');

        $response->assertSee(__('admin.daily_stats.invalid_date'));
        $response->assertViewHas('day', '2026-09-19');
    }

    public function test_a_valid_date_shows_no_warning(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get('/admin/daily-stats?mode=range&from=2026-09-01&to=2026-09-10');

        $response->assertViewHas('invalidDateFilter', false);
        $response->assertViewHas('rangeFrom', '2026-09-01');
    }
}
