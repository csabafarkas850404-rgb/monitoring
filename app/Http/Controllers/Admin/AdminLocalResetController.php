<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LegalResetMode;
use App\Services\LocalEnvironmentResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Lokális reset: minden adat törlése + a kezdő admin újraseedelése (lásd
 * LocalEnvironmentResetService), hogy a tesztelés elölről indítható legyen.
 *
 * A többi teszt-eszköznél (production = 404) szigorúbb: csak APP_ENV=local
 * alatt érhető el, minden más környezetben (dev, staging, production, testing)
 * 404 (route-szintű 'local-only' middleware, lásd EnsureLocalEnvironment).
 */
class AdminLocalResetController extends Controller
{
    public function index(): View
    {
        return view('admin.test.local-reset', [
            'adminEmail' => config('auth.initial_admin.email'),
            'legalRowCount' => DB::table('legal_documents')->count(),
        ]);
    }

    public function reset(Request $request, LocalEnvironmentResetService $reset): RedirectResponse
    {
        $data = $request->validate([
            'legal_mode' => ['required', Rule::enum(LegalResetMode::class)],
        ]);

        try {
            $steps = $reset->reset(LegalResetMode::from($data['legal_mode']));
        } catch (RuntimeException $exception) {
            return redirect()->route('admin.test.local-reset.index')->with('error', $exception->getMessage());
        }

        // A reset a sessiont is kiürítette (Redis) - a kérés végi
        // session-mentés nem éleszthet fel egy törölt userhez tartozó belépést.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', __('admin.test_local_reset.done').' '.implode(' ', $steps));
    }
}
