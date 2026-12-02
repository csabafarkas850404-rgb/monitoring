<?php

namespace App\Http\Controllers\Admin;

use App\Services\TransactionAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Tranzakciók (DynamoDB "payments" napló, lásd PaymentRecordService)
 * időbeli alakulása - chart-tal (sikeres vs. sikertelen vonal), szabad
 * időszak-választóval ("elmúlt X perc/óra/nap/hét/hónap/év"), opcionális
 * email- és pénznem-szűréssel.
 *
 * SZÁNDÉKOSAN egyetlen szerver-oldali render, nincs külön AJAX/JSON
 * endpoint - a form GET-tel submitol, a controller egyszer számolja ki a
 * teljes választ (chart-adat + összegzés + lista), a blade ezt ágyazza be
 * JSON-ként a Chart.js-nek (lásd resources/js/admin-transactions.js).
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:billing)
 * adja a jogosultságot - lásd AdminRefundController ugyanezt a mintát.
 */
class AdminTransactionController extends Controller
{
    public function index(Request $request, TransactionAnalyticsService $analytics): View
    {
        $amount = max(1, (int) $request->query('amount', 24));
        $unit = in_array($request->query('unit'), TransactionAnalyticsService::UNITS, true)
            ? $request->query('unit')
            : 'hour';
        $email = trim((string) $request->query('email', '')) ?: null;
        $currency = trim((string) $request->query('currency', '')) ?: null;

        $result = $analytics->query($amount, $unit, $email, $currency);

        // A fő (Chart.js, sikeres/sikertelen/egyéb vonal) chart mellé - lásd
        // /admin dashboard mintáját (regisztráció/bevétel/jelentés 3 chart-ja,
        // resources/views/admin/dashboard.blade.php) - itt is 3 chart van összesen:
        // a fentin kívül egy oszlopdiagram (összérték pénznemenként,
        // x-admin-bar-chart) és egy megoszlás (státuszok aránya,
        // x-admin-breakdown-chart) - mindkettő a projekt már meglévő,
        // JS-mentes chart-komponenseit használja, nem a Chart.js-t.
        $volumeChart = [
            'labels' => array_keys($result['volume_by_currency']),
            'counts' => array_values($result['volume_by_currency']),
        ];
        $volumeDisplayValues = array_map(
            fn (int $amountMinor) => number_format($amountMinor, 0, ',', ' '),
            $volumeChart['counts']
        );

        $statusLabels = __('admin.transactions.status_labels');
        $statusBreakdown = collect($result['status_counts'])
            ->map(fn (int $count, string $status) => [
                'label' => $statusLabels[$status] ?? $statusLabels['unknown'],
                'count' => $count,
                'variant' => $status,
            ])
            ->values()
            ->all();

        return view('admin.transactions.index', [
            'amount' => $amount,
            'unit' => $unit,
            'email' => $email,
            'currency' => $currency,
            'currencies' => array_keys(config('pricing.locale_by_currency', [])),
            'result' => $result,
            'volumeChart' => $volumeChart,
            'volumeDisplayValues' => $volumeDisplayValues,
            'statusBreakdown' => $statusBreakdown,
        ]);
    }
}
