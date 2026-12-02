<?php

namespace App\Http\Controllers\Admin;

use App\Models\Invoice;
use App\Models\Refund;
use App\Services\AdminDashboardSummaryService;
use App\Services\InvoiceReconciliationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Élő betekintés az App\Console\Commands\ReconcileInvoicesCommand (naponta
 * ütemezett) ellenőrzéseibe - anélkül, hogy meg kellene várni a következő
 * email-riasztást, vagy artisan parancsot kellene futtatni.
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:billing)
 * adja a jogosultságot - Superadmin ÉS BillingAdmin éri el (lásd
 * config/admin-roles.php) -, ezért itt SZÁNDÉKOSAN nincs saját
 * konstruktor-middleware (lásd AdminUserController ugyanezt a mintát).
 */
class AdminReconciliationController extends Controller
{
    /**
     * Mindig friss (cache nélküli) egyeztetés - ez az oldal célja. Az eredmény a vezérlőpult
     * teendő-számait is frissíti (AdminDashboardSummaryService::rememberReconciliationCounts()),
     * így a kettő nem mutat eltérő számot.
     */
    public function index(InvoiceReconciliationService $reconciliationService, AdminDashboardSummaryService $dashboardSummary): View
    {
        $result = $reconciliationService->reconcile();
        $dashboardSummary->rememberReconciliationCounts($result);

        return view('admin.reconciliation.index', [
            'result' => $result,
        ]);
    }

    /**
     * A helybizonyíték-eltérés (lásd InvoiceReconciliationService::
     * locationEvidenceMismatches()) átnézettnek jelölése: az admin
     * megállapította, hogy a számlázási cím országa helyes (pl. külföldi
     * kártya). A jelölés a módosítási naplóba kerül (Invoice audit), és a
     * vevő ugyanazon ország- és kártya-ország-párosára a későbbi számlákra is
     * érvényes. A már átnézett számla jelölése nem változik.
     */
    public function markLocationEvidenceReviewed(Invoice $invoice): RedirectResponse
    {
        if ($invoice->location_evidence_reviewed_at === null) {
            $invoice->forceFill(['location_evidence_reviewed_at' => now()])->save();
        }

        return redirect()->route('admin.reconciliation.index')
            ->with('success', __('admin.reconciliation.location_evidence_reviewed', ['id' => $invoice->id]));
    }

    /**
     * Az utólag meghiúsult visszatérítés (lásd InvoiceReconciliationService::
     * failedRefunds()) átnézettnek jelölése: az admin a pénzt másképp
     * visszajuttatta a vevőnek, vagy a helyesbítést egyeztette a
     * könyvelővel. A jelölés a módosítási naplóba kerül (Refund audit).
     */
    public function markFailedRefundReviewed(Refund $refund): RedirectResponse
    {
        if ($refund->status === 'failed') {
            $refund->update([
                'status' => 'failed_reviewed',
                'metadata' => [...($refund->metadata ?? []), 'failure_reviewed_at' => now()->toIso8601String()],
            ]);
        }

        return redirect()->route('admin.reconciliation.index')
            ->with('success', __('admin.reconciliation.failed_refund_reviewed', ['id' => $refund->provider_refund_id]));
    }
}
