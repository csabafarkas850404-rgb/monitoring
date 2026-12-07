<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Http\Requests\StatusPageRequest;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\StatusPage;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Domain\Monitoring\Services\StatusPageData;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A felhasználó státuszoldalainak kezelése (lista, létrehozás, szerkesztés,
 * törlés). A publikus megjelenítés a PublicStatusPageController dolga.
 */
class StatusPageController extends Controller
{
    public function index(Request $request, MonitorPlanLimits $limits): View
    {
        Gate::authorize('viewAny', StatusPage::class);

        return view('monitoring.status-pages.index', [
            'plan' => $limits->plan($request->user()),
            'canCreate' => $limits->canCreateStatusPage($request->user()),
            'pages' => StatusPage::query()->where('user_id', $request->user()->id)->withCount('monitors')->orderBy('title')->get(),
        ]);
    }

    public function create(Request $request, MonitorPlanLimits $limits): View|RedirectResponse
    {
        Gate::authorize('create', StatusPage::class);

        if (! $limits->canCreateStatusPage($request->user())) {
            return $this->limitReached($request, $limits);
        }

        return view('monitoring.status-pages.create', $this->formData($request, new StatusPage(['is_public' => true])));
    }

    public function store(StatusPageRequest $request, MonitorPlanLimits $limits): RedirectResponse
    {
        Gate::authorize('create', StatusPage::class);

        if (! $limits->canCreateStatusPage($request->user())) {
            return $this->limitReached($request, $limits);
        }

        $page = new StatusPage($this->attributes($request));
        $page->user()->associate($request->user());
        $page->save();
        $page->monitors()->sync($request->monitorSync());

        return redirect()->route('status-pages.index')->with('success', __('monitoring.status_page.flash.created'));
    }

    public function edit(Request $request, StatusPage $statusPage): View
    {
        Gate::authorize('update', $statusPage);

        return view('monitoring.status-pages.edit', $this->formData($request, $statusPage));
    }

    public function update(StatusPageRequest $request, StatusPage $statusPage): RedirectResponse
    {
        Gate::authorize('update', $statusPage);

        $attributes = $this->attributes($request);

        if ($request->boolean('remove_password')) {
            $attributes['password_hash'] = null;
        } elseif (! isset($attributes['password_hash'])) {
            unset($attributes['password_hash']);
        }

        $statusPage->fill($attributes)->save();
        $statusPage->monitors()->sync($request->monitorSync());
        StatusPageData::forget($statusPage);

        return redirect()->route('status-pages.index')->with('success', __('monitoring.status_page.flash.updated'));
    }

    public function destroy(StatusPage $statusPage): RedirectResponse
    {
        Gate::authorize('delete', $statusPage);

        StatusPageData::forget($statusPage);
        $statusPage->delete();

        return redirect()->route('status-pages.index')->with('success', __('monitoring.status_page.flash.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(StatusPageRequest $request): array
    {
        return [
            'title' => $request->validated('title'),
            'slug' => $request->validated('slug'),
            'is_public' => $request->boolean('is_public'),
            'password_hash' => $request->filled('password') ? $request->validated('password') : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request, StatusPage $page): array
    {
        $selected = $page->exists
            ? $page->monitors()->get()->mapWithKeys(fn (Monitor $monitor): array => [$monitor->id => ['display_name' => $monitor->pivot->display_name, 'sort_order' => $monitor->pivot->sort_order]])->all()
            : [];

        return [
            'page' => $page,
            'monitors' => Monitor::query()->where('user_id', $request->user()->id)->orderBy('name')->get(),
            'selected' => $selected,
        ];
    }

    private function limitReached(Request $request, MonitorPlanLimits $limits): RedirectResponse
    {
        $plan = $limits->plan($request->user());

        return redirect()->route('status-pages.index')->with('error', __('monitoring.plan.status_page_limit_reached', ['limit' => $plan->statusPageLimit(), 'plan' => $plan->label()]));
    }
}
