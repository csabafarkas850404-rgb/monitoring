<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExpirationCategory;
use App\Http\Requests\StoreExpirationRequest;
use App\Models\Expiration;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Admin "Lejáratok" oldal: minden lejárattal rendelkező dolog egy helyen
 * (App\Models\Expiration). A kézi tételek szabadon szerkeszthetők; az
 * automatikusakat (TLS-tanúsítványok, lásd App\Services\ExpirationService)
 * a napi expirations:check parancs tartja karban, ezért itt nem
 * módosíthatók/törölhetők.
 */
class AdminExpirationController extends Controller
{
    public function index(): View
    {
        return view('admin.expirations.index', [
            'expirations' => Expiration::orderBy('expires_on')->get(),
            'notifyDaysBefore' => config('expirations.notify_days_before', []),
            'hasRecipients' => config('mail.error_addresses', []) !== [],
        ]);
    }

    public function create(): View
    {
        return view('admin.expirations.form', [
            'expiration' => new Expiration,
            'categories' => ExpirationCategory::cases(),
        ]);
    }

    public function store(StoreExpirationRequest $request): RedirectResponse
    {
        Expiration::create($request->validated());

        return redirect()->route('admin.expirations.index')->with('success', __('admin.expirations.saved'));
    }

    public function edit(Expiration $expiration): View
    {
        abort_if($expiration->isAutomatic(), 403);

        return view('admin.expirations.form', [
            'expiration' => $expiration,
            'categories' => ExpirationCategory::cases(),
        ]);
    }

    public function update(StoreExpirationRequest $request, Expiration $expiration): RedirectResponse
    {
        abort_if($expiration->isAutomatic(), 403);

        $expiration->update($request->validated());

        return redirect()->route('admin.expirations.index')->with('success', __('admin.expirations.saved'));
    }

    public function destroy(Expiration $expiration): RedirectResponse
    {
        abort_if($expiration->isAutomatic(), 403);

        $expiration->delete();

        return redirect()->route('admin.expirations.index')->with('success', __('admin.expirations.deleted'));
    }
}
