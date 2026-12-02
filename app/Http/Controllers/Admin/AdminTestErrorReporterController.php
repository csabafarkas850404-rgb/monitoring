<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ErrorReporterTestException;
use App\Models\ReportedError;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Hibabejelentő teszt: szándékosan dobott kivételek,
 * amelyeken végigpróbálható a teljes lánc - rögzítés a reported_errors
 * táblába, a felhasználónak mutatott barátságos hibaoldal "értesítést kérek a
 * javításról" feliratkozó formmal, majd az admin felületen a megoldottnak
 * jelölés és az értesítő e-mail. Minden forgatókönyv saját sorból dob, így
 * külön hibának (signature) számít.
 *
 * Csak nem-production környezetben érhető el, ugyanúgy, mint a többi
 * teszt-eszköz (route-szintű 'non-production' middleware, lásd EnsureNotProduction).
 */
class AdminTestErrorReporterController extends Controller
{
    public function index(): View
    {
        return view('admin.test.error-reporter', [
            'enabled' => (bool) config('error-reporter.enabled', true),
            'errors' => ReportedError::query()
                ->where('exception_class', ErrorReporterTestException::class)
                ->withCount('subscriptions')
                ->latest('updated_at')
                ->limit(20)
                ->get(),
        ]);
    }

    public function web(): never
    {
        throw new ErrorReporterTestException('Teszt hiba: weboldal (HTML) kérés');
    }

    public function json(): never
    {
        throw new ErrorReporterTestException('Teszt hiba: JSON (API) kérés');
    }
}
