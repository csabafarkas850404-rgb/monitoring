<?php

namespace App\Services;

use App\Enums\AppealStatus;
use App\Enums\ErrorStatus;
use App\Enums\Gender;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\ReportPriority;
use App\Enums\ReportStatus;
use App\Enums\SupportTicketStatus;
use App\Models\Invoice;
use App\Models\LoggedEvent;
use App\Models\Profile;
use App\Models\ReportedError;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Az /admin vezérlőpult "Teendők" panelje és a grafikonjai (regisztrációk,
 * bevétel, bejelentések, nemek megoszlása) adatait állítja elő - lásd
 * App\Http\Controllers\Admin\AdminDashboardController és
 * resources/views/admin/dashboard.blade.php.
 */
class AdminDashboardSummaryService
{
    private const string RECONCILIATION_CACHE_KEY = 'admin_dashboard_reconciliation_summary';

    /**
     * A cache-ben a sikertelen egyeztetés jelzője (a sikeres eredmény egy tömb).
     */
    private const string RECONCILIATION_FAILED = 'failed';

    /**
     * Az egyeztetés teendő-kategóriái (lásd InvoiceReconciliationService::reconcile()).
     *
     * @var list<string>
     */
    private const array RECONCILIATION_CATEGORIES = [
        'failed_invoices',
        'stuck_pending',
        'unarchived',
        'unsent',
        'failed_cancellations',
        'failed_sends',
        'failed_partial_credit_notes',
        'stuck_pending_partial_credit_notes',
        'undocumented_refunds',
        'failed_refunds',
        'amount_mismatches',
        'location_evidence_mismatches',
        'orphaned_payments',
        'stripe_unrecorded_charges',
        'stripe_refund_mismatches',
        'stripe_check_errors',
    ];

    /**
     * @return list<array{count: int, label: string, desc: string, url: string, severity: string}>
     */
    public function todos(): array
    {
        $todos = [];

        $pendingReports = UserReport::where('status', ReportStatus::Pending)->count();

        if ($pendingReports > 0) {
            $criticalReports = UserReport::where('status', ReportStatus::Pending)
                ->where('ai_priority', ReportPriority::Critical)
                ->count();

            $desc = $criticalReports > 0
                ? __('admin.dashboard_todo.pending_reports_desc_with_critical', ['critical' => $criticalReports])
                : __('admin.dashboard_todo.pending_reports_desc');

            $todos[] = [
                'count' => $pendingReports,
                'label' => __('admin.dashboard_todo.pending_reports', ['count' => $pendingReports]),
                'desc' => $desc,
                'url' => route('admin.reports.index'),
                'severity' => $criticalReports > 0 ? 'danger' : 'warning',
            ];
        }

        $pendingAppeals = UserReportAppeal::where('status', AppealStatus::Pending)->count();

        if ($pendingAppeals > 0) {
            $todos[] = [
                'count' => $pendingAppeals,
                'label' => __('admin.dashboard_todo.pending_appeals', ['count' => $pendingAppeals]),
                'desc' => __('admin.dashboard_todo.pending_appeals_desc'),
                'url' => route('admin.reports.index', ['tab' => 'appeals']),
                'severity' => 'warning',
            ];
        }

        $pendingSupportTickets = SupportTicket::where('status', SupportTicketStatus::Open)->count();

        if ($pendingSupportTickets > 0) {
            $todos[] = [
                'count' => $pendingSupportTickets,
                'label' => __('admin.dashboard_todo.pending_support_tickets', ['count' => $pendingSupportTickets]),
                'desc' => __('admin.dashboard_todo.pending_support_tickets_desc'),
                'url' => route('admin.support-tickets.index', ['status' => SupportTicketStatus::Open->value]),
                'severity' => 'warning',
            ];
        }

        $openErrors = ReportedError::where('status', ErrorStatus::Open)->count();

        if ($openErrors > 0) {
            $todos[] = [
                'count' => $openErrors,
                'label' => __('admin.dashboard_todo.open_errors', ['count' => $openErrors]),
                'desc' => __('admin.dashboard_todo.open_errors_desc'),
                'url' => route('admin.error-reporter.index'),
                'severity' => 'warning',
            ];
        }

        // A queue job / artisan parancs hibái (pl. egy elhasaló számla- vagy e-mail-job) nem
        // kerülnek a reported_errors-ba, csak a Naplózott események közé.
        $openJobErrors = LoggedEvent::openJobErrors()->count();

        if ($openJobErrors > 0) {
            $todos[] = [
                'count' => $openJobErrors,
                'label' => __('admin.dashboard_todo.open_job_errors', ['count' => $openJobErrors]),
                'desc' => __('admin.dashboard_todo.open_job_errors_desc'),
                'url' => route('admin.logged-events.index'),
                'severity' => 'warning',
            ];
        }

        foreach ($this->reconciliationTodos() as $todo) {
            $todos[] = $todo;
        }

        return $todos;
    }

    /**
     * A teljes egyeztetés (lásd InvoiceReconciliationService::reconcile())
     * napi DynamoDB Query-ket is futtat (orphanedPayments()) - ezt oldalanként
     * lefuttatni túl költséges lenne, ezért 15 percre cache-eljük: a
     * dashboard emiatt legfeljebb 15 perces késéssel jelzi az eltéréseket,
     * cserébe nem terheli feleslegesen a DynamoDB-t minden egyes
     * megnyitáskor. Ha az egyeztetés hibára fut, egyetlen "nem futott le"
     * teendő jelenik meg (a többi panel működik), és 2 percig nem próbáljuk újra.
     *
     * @return list<array{count: int, label: string, desc: string, url: string, severity: string}>
     */
    private function reconciliationTodos(): array
    {
        $counts = Cache::get(self::RECONCILIATION_CACHE_KEY);

        if ($counts === null) {
            try {
                $result = app(InvoiceReconciliationService::class)->reconcile();
            } catch (Throwable $e) {
                // Egy elérhetetlen DynamoDB (orphanedPayments()) vagy adatbázis-hiba ne vigye el
                // az egész vezérlőpultot - épp ilyenkor van rá a legnagyobb szükség. A hibát
                // jelezzük, és rövid ideig nem próbáljuk újra, hogy ne minden betöltés várjon
                // a (újrapróbálkozó) SDK-időkorlátra.
                report($e);
                Cache::put(self::RECONCILIATION_CACHE_KEY, self::RECONCILIATION_FAILED, now()->addMinutes(2));

                return [$this->reconciliationFailedTodo()];
            }

            $counts = $this->rememberReconciliationCounts($result);
        }

        if ($counts === self::RECONCILIATION_FAILED) {
            return [$this->reconciliationFailedTodo()];
        }

        $todos = [];

        foreach (self::RECONCILIATION_CATEGORIES as $category) {
            $count = $counts[$category] ?? 0;

            if ($count > 0) {
                $todos[] = [
                    'count' => $count,
                    'label' => __('admin.reconciliation.'.$category).' ('.$count.')',
                    'desc' => __('admin.reconciliation.'.$category.'_desc'),
                    'url' => route('admin.reconciliation.index'),
                    'severity' => 'danger',
                ];
            }
        }

        return $todos;
    }

    /**
     * Egy már lefutott egyeztetés kategóriánkénti darabszámait teszi a vezérlőpult 15 perces
     * cache-ébe. Az Egyeztetés oldal (AdminReconciliationController) is hívja a saját friss
     * eredményével: egy javítás után a vezérlőpult rögtön az új számokat mutatja, és a
     * következő betöltésnek nem kell újra lefuttatnia a DynamoDB-lekérdezéseket.
     *
     * @param  array<string, mixed>  $reconcileResult  InvoiceReconciliationService::reconcile()
     * @return array<string, int>
     */
    public function rememberReconciliationCounts(array $reconcileResult): array
    {
        $counts = [];

        foreach (self::RECONCILIATION_CATEGORIES as $category) {
            $counts[$category] = is_countable($reconcileResult[$category] ?? null) ? count($reconcileResult[$category]) : 0;
        }

        Cache::put(self::RECONCILIATION_CACHE_KEY, $counts, now()->addMinutes(15));

        return $counts;
    }

    /**
     * @return array{count: int, label: string, desc: string, url: string, severity: string}
     */
    private function reconciliationFailedTodo(): array
    {
        return [
            'count' => 1,
            'label' => __('admin.dashboard_todo.reconciliation_failed'),
            'desc' => __('admin.dashboard_todo.reconciliation_failed_desc'),
            'url' => route('admin.reconciliation.index'),
            'severity' => 'danger',
        ];
    }

    /**
     * Az elmúlt N nap napi regisztrációszáma - a hiányzó (regisztráció
     * nélküli) napok explicit 0-val szerepelnek, hogy a grafikon oszlopai
     * folytonosak maradjanak.
     *
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function registrationsChartData(int $days = 14): array
    {
        $since = Carbon::now()->subDays($days - 1)->startOfDay();

        $counts = User::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $values = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i);
            $key = $date->format('Y-m-d');

            $labels[] = $date->format('m.d.');
            $values[] = (int) ($counts[$key] ?? 0);
        }

        return ['labels' => $labels, 'counts' => $values];
    }

    /**
     * Az elmúlt N nap napi bevétele (ténylegesen kiállított/kiküldött
     * számlák total összege, a legkisebb pénznemegységben - lásd
     * database/migrations/2026_08_20_090209_create_invoices_table.php).
     * Csak type=Invoice (a credit_note sorok, amik a visszatérítéseket
     * negatív összeggel jelölik, szándékosan NEM csökkentik itt a bevételt -
     * lásd App\Http\Controllers\Admin\AdminRefundController a
     * visszatérítések saját nézetéért), és csak ISSUED_AT szerint, mert egy
     * még "pending" (ki nem állított) számla nem valós bevétel.
     *
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function revenueChartData(int $days = 14): array
    {
        $since = Carbon::now()->subDays($days - 1)->startOfDay();

        $sums = Invoice::query()
            ->where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            // Csak az alap pénznemben kiállított számlák: más pénznemű
            // összegeket nem lehet értelmesen összeadni (a grafikon az alap
            // pénznem feliratával jelenik meg).
            ->where('currency', config('invoicing.currency'))
            ->where('issued_at', '>=', $since)
            ->selectRaw('DATE(issued_at) as day, SUM(total) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $values = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i);
            $key = $date->format('Y-m-d');

            $labels[] = $date->format('m.d.');
            $values[] = (int) ($sums[$key] ?? 0);
        }

        return ['labels' => $labels, 'counts' => $values];
    }

    /**
     * Az elmúlt N nap napi bejelentés-száma (App\Models\UserReport) - a
     * moderációs terhelés trendje, ugyanaz a zero-fill minta, mint
     * registrationsChartData()-nál.
     *
     * @return array{labels: list<string>, counts: list<int>}
     */
    public function reportsChartData(int $days = 14): array
    {
        $since = Carbon::now()->subDays($days - 1)->startOfDay();

        $counts = UserReport::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $values = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i);
            $key = $date->format('Y-m-d');

            $labels[] = $date->format('m.d.');
            $values[] = (int) ($counts[$key] ?? 0);
        }

        return ['labels' => $labels, 'counts' => $values];
    }

    /**
     * A userek nem szerinti megoszlása. A "nincs megadva" sor NEM
     * Profile::whereNull('gender')-ből jön - lásd App\Models\Profile
     * docblockja: a profiles sor csak AKKOR jön létre, amikor a user először
     * elmenti a nemét (ProfileController::update() firstOrNew()+save()),
     * tehát egy még profilt nem töltő usernek egyáltalán NINCS profiles
     * sora, nem egy null gender-ű sora - a "nincs megadva" ezért az összes
     * user és a (férfi+nő) különbsége, ami mindkét esetet lefedi (nincs
     * profiles sor, VAGY - pl. egy törölt/anonimizált usernél, lásd
     * AccountDeletionService::deleteAccount() - van sor, de a gender null-ra
     * van visszaállítva).
     *
     * toBase()-szel kérdezzük le (nem sima Eloquent pluck()-kal), mert a
     * `gender` oszlop a Profile modellen Gender enumra van cast-olva
     * (lásd App\Models\Profile::casts()) - Eloquent pluck() enum-példányokat
     * adna vissza kulcsként, ami illegális array-kulcs lenne.
     *
     * A számokat 10 percre cache-eljük (a címkéket nem, azok nyelvfüggők):
     * két teljes táblás számolás (profiles GROUP BY, users COUNT) minden
     * dashboard-betöltésnél felesleges egy tájékoztató jellegű grafikonhoz -
     * ugyanaz a megfontolás, mint a reconciliationTodos() cache-énél.
     *
     * @return list<array{label: string, count: int, variant: string}>
     */
    public function genderBreakdown(): array
    {
        [$male, $female, $userCount] = Cache::remember('admin_dashboard_gender_counts', now()->addMinutes(10), function () {
            $counts = Profile::query()->toBase()
                ->whereNotNull('gender')
                ->selectRaw('gender, COUNT(*) as total')
                ->groupBy('gender')
                ->pluck('total', 'gender');

            return [
                (int) ($counts[Gender::Male->value] ?? 0),
                (int) ($counts[Gender::Female->value] ?? 0),
                User::count(),
            ];
        });

        $unset = max(0, $userCount - $male - $female);

        return [
            ['label' => __('admin.dashboard_chart.gender_male'), 'count' => $male, 'variant' => 'male'],
            ['label' => __('admin.dashboard_chart.gender_female'), 'count' => $female, 'variant' => 'female'],
            ['label' => __('admin.dashboard_chart.gender_unset'), 'count' => $unset, 'variant' => 'unset'],
        ];
    }
}
