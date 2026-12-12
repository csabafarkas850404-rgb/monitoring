<?php

namespace App\Http\Controllers;

use App\Http\Requests\MaintenanceWindowRequest;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Services\MaintenanceWindows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Karbantartási ablakok: a felhasználó előre megadja, mikor nem kell ellenőrizni (és riasztani) egy monitort
 * vagy az összeset. Csak a tulajdonosé; más ablakára 404 jön, hogy a létezése se derüljön ki.
 */
class MaintenanceWindowController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('monitoring.maintenance.index', [
            'windows' => MaintenanceWindow::query()
                ->with('monitor')
                ->where('user_id', $user->id)
                ->where('ends_at', '>', now()->subDays(7))
                ->orderByDesc('starts_at')
                ->limit(100)
                ->get(),
            'monitors' => Monitor::query()->where('user_id', $user->id)->orderBy('name')->get(['id', 'name']),
            'timezone' => $user->displayTimezone(),
        ]);
    }

    public function store(MaintenanceWindowRequest $request): RedirectResponse
    {
        $window = new MaintenanceWindow([
            'title' => $request->validated('title') ?: null,
            'starts_at' => $request->startsAt(),
            'ends_at' => $request->endsAt(),
        ]);
        $window->user()->associate($request->user());
        $window->monitor_id = $request->monitorId();
        $window->save();

        MaintenanceWindows::forget($request->user()->id);

        return redirect()->route('maintenance.index')->with('success', __('monitoring.maintenance.flash.created'));
    }

    public function destroy(Request $request, MaintenanceWindow $window): RedirectResponse
    {
        abort_unless($window->user_id === $request->user()->id, 404);

        $window->delete();
        MaintenanceWindows::forget($request->user()->id);

        return redirect()->route('maintenance.index')->with('success', __('monitoring.maintenance.flash.deleted'));
    }
}
