<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\ReportReason;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\LoggedEvent;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserReport;
use App\Services\AdminDashboardSummaryService;
use App\Services\InvoiceReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Az admin vezérlőpult (App\Http\Controllers\Admin\AdminDashboardController)
 * és az adatait adó App\Services\AdminDashboardSummaryService lefedése - elsősorban a
 * regisztráció mellé bevezetett bevétel/bejelentés/nem-megoszlás
 * grafikonokra.
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_an_admin_sees_the_dashboard_with_all_charts(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSee(__('admin.dashboard_chart.title'));
        $response->assertSee(strip_tags(__('admin.dashboard_chart.revenue_title', ['currency' => config('invoicing.currency')])));
        $response->assertSee(__('admin.dashboard_chart.reports_title'));
        $response->assertSee(__('admin.dashboard_chart.gender_title'));
    }

    public function test_revenue_chart_reflects_an_issued_invoice_but_not_a_pending_one(): void
    {
        $admin = $this->admin();
        $billingAccount = BillingAccount::create(['user_id' => User::factory()->create()->id, 'name' => 'Teszt Kft.']);

        Invoice::create([
            'billing_account_id' => $billingAccount->id,
            'idempotency_key' => 'issued-1',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Issued,
            'currency' => 'HUF',
            'total' => 12500,
            'issued_at' => now(),
        ]);

        Invoice::create([
            'billing_account_id' => $billingAccount->id,
            'idempotency_key' => 'pending-1',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Pending,
            'currency' => 'HUF',
            'total' => 99999,
        ]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSee('12 500');
        $response->assertDontSee('99 999');
    }

    public function test_revenue_chart_ignores_invoices_in_other_currencies(): void
    {
        $billingAccount = BillingAccount::create(['user_id' => User::factory()->create()->id, 'name' => 'Teszt Kft.']);

        Invoice::create([
            'billing_account_id' => $billingAccount->id,
            'idempotency_key' => 'eur-1',
            'type' => InvoiceType::Invoice,
            'provider' => 'billingo',
            'status' => InvoiceStatus::Issued,
            'currency' => 'EUR',
            'total' => 77777,
            'issued_at' => now(),
        ]);

        $data = app(AdminDashboardSummaryService::class)->revenueChartData();

        $this->assertSame(0, array_sum($data['counts']));
    }

    public function test_reports_chart_reflects_a_report_created_today(): void
    {
        $admin = $this->admin();
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        UserReport::create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'reason' => ReportReason::Other,
        ]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertViewHas('adminDashboardReportsChart', fn (array $chart) => array_sum($chart['counts']) === 1);
    }

    public function test_gender_breakdown_counts_male_female_and_unset_profiles(): void
    {
        $admin = $this->admin();

        User::factory()->create()->profile()->update(['gender' => Gender::Male]);
        User::factory()->create()->profile()->update(['gender' => Gender::Female]);
        User::factory()->withoutProfile()->create();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertViewHas('adminDashboardGenderBreakdown', function (array $rows) {
            $byVariant = collect($rows)->keyBy('variant');

            return $byVariant['male']['count'] >= 1
                && $byVariant['female']['count'] >= 1
                && $byVariant['unset']['count'] >= 1;
        });
    }

    public function test_gender_breakdown_is_cached_between_dashboard_loads(): void
    {
        $service = app(AdminDashboardSummaryService::class);
        User::factory()->create()->profile()->update(['gender' => Gender::Male]);
        $service->genderBreakdown();
        User::factory()->create()->profile()->update(['gender' => Gender::Male]);

        $rows = collect($service->genderBreakdown())->keyBy('variant');

        $this->assertSame(1, $rows['male']['count']);
    }

    public function test_an_open_support_ticket_shows_up_as_a_todo(): void
    {
        $admin = $this->admin();
        SupportTicket::create([
            'guest_email' => 'vendeg@example.com',
            'original_locale' => 'hu',
            'original_body' => 'Nem tudok belépni.',
        ]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertViewHas('adminDashboardTodos', function (array $todos) {
            return collect($todos)->contains(fn (array $todo) => $todo['url'] === route('admin.support-tickets.index', ['status' => 'open']));
        });
    }

    public function test_an_orphaned_payment_shows_up_as_a_reconciliation_todo(): void
    {
        $this->mock(InvoiceReconciliationService::class, function ($mock) {
            $mock->shouldReceive('reconcile')->once()->andReturn(['orphaned_payments' => [['payment_id' => 'p1'], ['payment_id' => 'p2']]]);
        });

        $response = $this->actingAs($this->admin())->get('/admin');

        $response->assertOk();
        $response->assertViewHas('adminDashboardTodos', function (array $todos) {
            return collect($todos)->contains(fn (array $todo) => $todo['count'] === 2
                && $todo['url'] === route('admin.reconciliation.index')
                && $todo['severity'] === 'danger');
        });
    }

    /**
     * Egy elhasaló egyeztetés (pl. elérhetetlen DynamoDB) nem viheti el a teljes
     * vezérlőpultot, és rövid ideig nem is próbálkozik újra minden betöltésnél.
     */
    public function test_a_failing_reconciliation_shows_a_single_todo_and_is_not_retried_on_the_next_load(): void
    {
        $this->mock(InvoiceReconciliationService::class, function ($mock) {
            $mock->shouldReceive('reconcile')->once()->andThrow(new RuntimeException('DynamoDB nem elérhető'));
        });
        $admin = $this->admin();

        $first = $this->actingAs($admin)->get('/admin');
        $second = $this->actingAs($admin)->get('/admin');

        $first->assertViewHas('adminDashboardTodos', fn (array $todos) => collect($todos)->contains(
            fn (array $todo) => $todo['label'] === __('admin.dashboard_todo.reconciliation_failed') && $todo['severity'] === 'danger'
        ));
        $second->assertSee(__('admin.dashboard_todo.reconciliation_failed'));
    }

    /**
     * A queue job / parancs hibák csak a Naplózott események közé kerülnek - a vezérlőpult
     * teendői között is meg kell jelenniük; a figyelmeztetés-szintű és a http-eredetű nem.
     */
    public function test_an_open_job_error_shows_up_as_a_todo(): void
    {
        foreach ([['console', 'error'], ['console', 'warning'], ['http', 'error']] as $index => [$origin, $level]) {
            LoggedEvent::create(['signature' => "sig-{$index}", 'origin' => $origin, 'level' => $level, 'message' => 'm', 'status' => 'OPEN']);
        }

        $response = $this->actingAs($this->admin())->get('/admin');

        $response->assertViewHas('adminDashboardTodos', fn (array $todos) => collect($todos)->contains(
            fn (array $todo) => $todo['url'] === route('admin.logged-events.index') && $todo['count'] === 1
        ));
    }

    public function test_no_support_ticket_todo_without_open_tickets(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertViewHas('adminDashboardTodos', function (array $todos) {
            return ! collect($todos)->contains(fn (array $todo) => str_contains($todo['url'], 'support-tickets'));
        });
    }

    /**
     * Az Egyeztetés oldal friss eredménye a vezérlőpult számait is frissíti - a vezérlőpult
     * nem futtatja újra az egyeztetést, és ugyanazt a számot mutatja.
     */
    public function test_opening_the_reconciliation_page_refreshes_the_dashboard_counts(): void
    {
        $this->mock(InvoiceReconciliationService::class, function ($mock) {
            $mock->shouldReceive('reconcile')->once()->andReturn(['orphaned_payments' => [['payment_id' => 'p1']]]);
        });
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/reconciliation');

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertViewHas('adminDashboardTodos', fn (array $todos) => collect($todos)->contains(
            fn (array $todo) => $todo['url'] === route('admin.reconciliation.index') && $todo['count'] === 1
        ));
    }
}
