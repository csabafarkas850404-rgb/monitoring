<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Monitoring\Services\MarketingAttributionReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * A regisztrációk csatornánkénti áttekintése (utm-forrás, médium, kampány): melyik posztolás, outreach vagy
 * partner hozott regisztrálót és fizető ügyfelet. Csak olvasható; az adatot a CaptureAttribution middleware és
 * a RecordSignupAttribution listener gyűjti.
 */
class AdminMarketingController extends Controller
{
    /** @var list<int> Az időszak-választó napjai (0 = minden idők). */
    public const array PERIODS = [7, 30, 90, 365, 0];

    public function index(Request $request, MarketingAttributionReport $report): View
    {
        $days = (int) $request->query('days', 30);
        $days = in_array($days, self::PERIODS, true) ? $days : 30;

        $rows = $report->rows($days === 0 ? null : $days);

        return view('admin.marketing.index', [
            'rows' => $rows,
            'days' => $days,
            'periods' => self::PERIODS,
            'totalSignups' => $rows->sum('signups'),
            'totalPaying' => $rows->sum('paying'),
            'truncated' => $rows->count() >= MarketingAttributionReport::MAX_ROWS,
        ]);
    }
}
