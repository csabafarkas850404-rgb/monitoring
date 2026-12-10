<?php

namespace App\Http\Controllers;

use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Models\StatusPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * A bejelentkezés utáni kezdőoldal. Akinek már van monitorja, a monitorok listájára kerül; aki most
 * kezdi, az első lépések listáját látja (első monitor, riasztási csatorna, státuszoldal, számlázási adatok).
 */
class HomeController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $user = auth()->user();

        if (Monitor::query()->where('user_id', $user->id)->exists()) {
            return redirect()->route('monitors.index');
        }

        return view('home', [
            'hasChannel' => AlertChannel::query()->where('user_id', $user->id)->exists(),
            'hasStatusPage' => StatusPage::query()->where('user_id', $user->id)->exists(),
            'hasBilling' => (bool) $user->billingAccount?->hasCompleteBillingDetails(),
        ]);
    }
}
