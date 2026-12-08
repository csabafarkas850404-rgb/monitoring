<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Az ügyfélcsoportok listája és törlése (ügynökségi csomagok). A csoportot a monitor űrlapján lehet
 * létrehozni és hozzárendelni; a csoport törlésekor a monitorok megmaradnak, csoport nélkül.
 */
class MonitorGroupController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', MonitorGroup::class);

        return view('monitoring.groups.index', [
            'groups' => MonitorGroup::query()->where('user_id', $request->user()->id)->withCount('monitors')->orderBy('name')->get(),
        ]);
    }

    public function destroy(MonitorGroup $group): RedirectResponse
    {
        Gate::authorize('delete', $group);

        $group->delete();

        return redirect()->route('groups.index')->with('success', __('monitoring.groups.flash.deleted'));
    }
}
