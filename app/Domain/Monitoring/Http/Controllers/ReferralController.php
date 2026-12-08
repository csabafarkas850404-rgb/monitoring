<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Services\ReferralService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Az ajánlóprogram: a meghívó link és a statisztika (bejelentkezve), valamint a publikus belépő link,
 * amely a kódot a sessionbe teszi és a regisztrációra visz. Mindkét oldal egy hosszú életű eszköz-sütit
 * is kitesz (ha még nincs), amellyel a saját meghívás (azonos böngésző) észlelhető.
 */
class ReferralController extends Controller
{
    public function index(Request $request, ReferralService $referrals): View
    {
        $user = $request->user();
        $referrals->rememberOwner($user, $request->ip(), $this->deviceId($request));

        return view('monitoring.referrals.index', [
            'link' => route('referrals.capture', $referrals->codeFor($user)),
            'stats' => $referrals->statsFor($user),
        ]);
    }

    public function capture(Request $request, string $code, ReferralService $referrals): RedirectResponse
    {
        if ($request->user() === null && $referrals->codeExists($code)) {
            $request->session()->put(ReferralService::SESSION_KEY, $code);
            $this->deviceId($request);
        }

        return redirect()->route($request->user() === null ? 'register' : 'monitors.index');
    }

    /**
     * Az eszköz-süti értéke; ha nincs, újat tesz ki (1 évre, csak HTTP-kérésekhez).
     */
    private function deviceId(Request $request): string
    {
        $existing = $request->cookie(ReferralService::DEVICE_COOKIE);

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $id = Str::random(32);
        Cookie::queue(Cookie::make(ReferralService::DEVICE_COOKIE, $id, 60 * 24 * 365, null, null, null, true, false, 'lax'));
        // A kérés további részében (és a tesztekben) is ez az érték látszik.
        $request->cookies->set(ReferralService::DEVICE_COOKIE, $id);

        return $id;
    }
}
