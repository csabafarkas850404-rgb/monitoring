<?php

namespace App\Http\Controllers\Admin;

use App\Services\PayoutReconciliationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Stripe\Exception\ExceptionInterface as StripeExceptionInterface;

/**
 * App\Services\InvoiceReconciliationService / AdminReconciliationController
 * a "Stripe-fizetés <-> helyi számla" szintet egyezteti - ez itt eggyel
 * "lejjebb" megy: egy konkrét, a bankszámlára ténylegesen kiutalt Stripe
 * payout (ami a banki kivonaton EGYETLEN sorként jelenik meg) mögé enged
 * belátni, milyen egyedi tranzakciókból állt össze, és azokhoz van-e helyi
 * számla - ezzel a banki kivonat és a könyvelés (Invoice-tábla) közti
 * egyeztetést támogatja, amit korábban csak kézzel, a Stripe Dashboardon
 * keresztül lehetett elvégezni.
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:billing)
 * adja a jogosultságot - Superadmin ÉS BillingAdmin éri el (lásd
 * config/admin-roles.php) -, ezért itt SZÁNDÉKOSAN nincs saját
 * konstruktor-middleware (lásd AdminUserController ugyanezt a mintát).
 */
class AdminPayoutReconciliationController extends Controller
{
    public function index(Request $request, PayoutReconciliationService $service): View
    {
        // Ugyanaz a "csendes kikapcsolás" minta, mint
        // LocalizedPriceService::localizedPrice()-nél: STRIPE_SECRET nélkül
        // (lokál/teszt) nem indítunk valódi Stripe API hívást.
        if (! filled(config('cashier.secret'))) {
            return view('admin.payout-reconciliation.index', [
                'payouts' => collect(),
                'hasMore' => false,
                'startingAfter' => null,
                'stripeNotConfigured' => true,
            ]);
        }

        $startingAfter = $request->query('starting_after');

        try {
            $result = $service->listPayouts($startingAfter, 25);
        } catch (StripeExceptionInterface $e) {
            report($e);

            return view('admin.payout-reconciliation.index', [
                'payouts' => collect(),
                'hasMore' => false,
                'startingAfter' => null,
                'stripeNotConfigured' => false,
                'error' => $e->getMessage(),
            ]);
        }

        return view('admin.payout-reconciliation.index', [
            'payouts' => collect($result['data']),
            'hasMore' => $result['has_more'],
            'startingAfter' => $startingAfter,
            'stripeNotConfigured' => false,
            'error' => null,
        ]);
    }

    public function show(string $payoutId, PayoutReconciliationService $service): View|RedirectResponse
    {
        try {
            $result = $service->reconcilePayout($payoutId);
        } catch (StripeExceptionInterface $e) {
            // Lásd AdminRefundController ugyanezt a catch-ágat: a
            // StripeExceptionInterface-t MIND az ApiErrorException (pl.
            // ismeretlen/törölt payout id), MIND az InvalidArgumentException
            // (hiányzó STRIPE_SECRET) implementálja.
            report($e);

            return redirect()->route('admin.payout-reconciliation.index')
                ->with('error', __('admin.payout_reconciliation.fetch_failed', ['error' => $e->getMessage()]));
        }

        return view('admin.payout-reconciliation.show', $result);
    }
}
