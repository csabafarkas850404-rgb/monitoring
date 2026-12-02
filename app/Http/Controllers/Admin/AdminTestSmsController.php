<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Throwable;

/**
 * SMS-küldés teszt: egy próba-SMS a megadott számra a JELENLEGI SMS_DRIVER-rel
 * (lásd config/login.php 'sms' és AppServiceProvider) - lokálisan a `log`
 * driverrel a logba kerül, `sns` driverrel valódi AWS SNS-küldés történik
 * (helyben is, a pre-prod környezetben is). Ugyanazt a küldő-szolgáltatást
 * (SmsSender) és ugyanazt az országszűrést (login.sms.allowed_countries,
 * "SMS pumping" elleni védelem) használja, mint a telefonos belépés.
 *
 * Csak nem-production környezetben érhető el, ugyanúgy, mint a többi
 * teszt-eszköz (route-szintű 'non-production' middleware, lásd EnsureNotProduction).
 */
class AdminTestSmsController extends Controller
{
    public function index(): View
    {
        return view('admin.test.sms', [
            'driver' => config('login.sms.driver'),
            'region' => config('services.sns.region'),
            'senderId' => config('services.sns.sender_id'),
            'allowedCountries' => config('login.sms.allowed_countries'),
        ]);
    }

    public function send(Request $request, SmsSender $smsSender): RedirectResponse
    {
        $allowedCountries = config('login.sms.allowed_countries');

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $phoneNumber = PhoneNumber::normalize($data['phone'], $allowedCountries[0] ?? 'HU');

        if ($phoneNumber === null) {
            return back()->withInput()->withErrors(['phone' => __('admin.test_sms.invalid_number')]);
        }

        if (! in_array(PhoneNumber::region($phoneNumber), $allowedCountries, true)) {
            return back()->withInput()->withErrors(['phone' => __('admin.test_sms.country_not_allowed', ['countries' => implode(', ', $allowedCountries)])]);
        }

        try {
            $smsSender->send($phoneNumber, __('admin.test_sms.message', ['app' => config('app.name')]));
        } catch (Throwable $exception) {
            // Az SnsSmsSender kivétele már maszkolt számot és csak az AWS hibakódot tartalmazza.
            return back()->withInput()->with('error', __('admin.test_sms.failed', ['error' => $exception->getMessage()]));
        }

        return back()->with('success', __('admin.test_sms.sent', [
            'driver' => config('login.sms.driver'),
            'number' => PhoneNumber::mask($phoneNumber),
        ]));
    }
}
