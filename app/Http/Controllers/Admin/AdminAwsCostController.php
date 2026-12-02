<?php

namespace App\Http\Controllers\Admin;

use App\Services\AwsCostService;
use App\Services\DailyStatsService;
use App\Services\LocalizedPriceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/**
 * Egy hónap AWS-költsége (App\Services\AwsCostService, Cost Explorer)
 * szolgáltatásonként, szembeállítva ugyanazon hónap BRUTTÓ Stripe-bevételével
 * (a daily_stats archívumból, lásd App\Services\DailyStatsService: a sikeres
 * tranzakciók összege pénznemenként, a Stripe-díj és a visszatérítések
 * levonása előtt - lásd /admin/docs/aws-cost-explorer-setup, 2026-09-17-i
 * döntés).
 *
 * A Cost Explorer hívás FIZETŐS (kb. 0,01 USD), ezért az index() soha nem hív
 * AWS-t: csak az utoljára lekérdezett, eltárolt eredményt mutatja. Új
 * lekérdezés kizárólag a refresh() (POST) végponton át fut, az admin
 * kifejezett, megerősített gombnyomására.
 *
 * A két oldal különböző pénznemű (az AWS USD-ben számláz, a bevétel
 * HUF/EUR/USD/AUD), átváltás nincs: az összegek egymás mellett jelennek meg.
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:billing)
 * adja a jogosultságot - lásd AdminTransactionController ugyanezt a mintát.
 */
class AdminAwsCostController extends Controller
{
    public function index(Request $request, AwsCostService $awsCost, DailyStatsService $dailyStats, LocalizedPriceService $prices): View
    {
        $month = $awsCost->resolveMonth($request->query('month'));

        return view('admin.aws-cost.index', [
            'month' => $month,
            'months' => $awsCost->selectableMonths(),
            'enabled' => $awsCost->isEnabled(),
            'cost' => $awsCost->storedCost($month),
            'revenue' => $this->grossRevenue($month->year, $month->month, $dailyStats, $prices),
        ]);
    }

    /**
     * Az egyetlen hely, ahol az oldal AWS-hívást indít (fizetős, kb. 0,01 USD):
     * lásd a route throttle-jét és az űrlap megerősítő kérdését.
     */
    public function refresh(Request $request, AwsCostService $awsCost): RedirectResponse
    {
        $month = $awsCost->resolveMonth($request->input('month'));
        $result = $awsCost->refresh($month);

        $redirect = redirect()->route('admin.aws-cost.index', ['month' => $month->format('Y-m')]);

        if (! $result['enabled']) {
            return $redirect->with('error', __('aws-cost.setup.disabled'));
        }

        if ($result['error'] !== null) {
            return $redirect->with('error', __('aws-cost.setup.error', ['error' => $result['error']]));
        }

        return $redirect->with('success', __('aws-cost.fetched', ['month' => $month->translatedFormat('Y. F')]));
    }

    /**
     * @return list<array{currency: string, formatted: string, count: int}>
     */
    private function grossRevenue(int $year, int $month, DailyStatsService $dailyStats, LocalizedPriceService $prices): array
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $byCurrency = $dailyStats->paymentsByCurrencyForDateRange($from, $from->copy()->endOfMonth());

        ksort($byCurrency);

        $revenue = [];

        foreach ($byCurrency as $currency => $summary) {
            $revenue[] = [
                'currency' => $currency,
                'formatted' => $prices->formatAmount((int) ($summary['volume'] ?? 0), $currency),
                'count' => (int) ($summary['count'] ?? 0),
            ];
        }

        return $revenue;
    }
}
