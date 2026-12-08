<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Services\ReferralService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Az ajánlóprogram: a meghívó link és a statisztika (bejelentkezve), valamint a publikus belépő link,
 * amely a kódot a sessionbe teszi és a regisztrációra visz.
 */
class ReferralController extends Controller
{
    public function index(Request $request, ReferralService $referrals): View
    {
        $user = $request->user();

        return view('monitoring.referrals.index', [
            'link' => route('referrals.capture', $referrals->codeFor($user)),
            'stats' => $referrals->statsFor($user),
        ]);
    }

    public function capture(Request $request, string $code, ReferralService $referrals): RedirectResponse
    {
        if ($request->user() === null && $referrals->codeExists($code)) {
            $request->session()->put(ReferralService::SESSION_KEY, $code);
        }

        return redirect()->route($request->user() === null ? 'register' : 'monitors.index');
    }
}
