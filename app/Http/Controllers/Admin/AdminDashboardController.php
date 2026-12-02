<?php

namespace App\Http\Controllers\Admin;

use App\Services\AdminDashboardSummaryService;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

/**
 * Az admin vezérlőpult (GET /admin): a "Teendők" panel, a regisztrációs, a
 * bevételi és a bejelentési grafikon, a nemek szerinti megoszlás és a
 * csoportcsempék - az adatokat az AdminDashboardSummaryService adja.
 */
class AdminDashboardController extends Controller
{
    public function __invoke(AdminDashboardSummaryService $summary): View
    {
        return view('admin.dashboard', [
            'adminDashboardTodos' => $summary->todos(),
            'adminDashboardChart' => $summary->registrationsChartData(),
            'adminDashboardRevenueChart' => $summary->revenueChartData(),
            'adminDashboardReportsChart' => $summary->reportsChartData(),
            'adminDashboardGenderBreakdown' => $summary->genderBreakdown(),
            'adminDashboardCurrency' => config('invoicing.currency'),
        ]);
    }
}
