<?php

namespace App\Http\Controllers;

use App\Enums\AppealStatus;
use App\Http\Requests\StoreAppealRequest;
use App\Models\UserReportAppeal;
use App\Services\WithdrawalRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Felfüggesztett (lásd App\Services\UserSafetyService::suspend()) userek
 * fellebbezés-oldala - erre irányítja őket a App\Http\Middleware\
 * EnsureAccountNotSuspended MINDEN más oldalról.
 */
class AppealController extends Controller
{
    public function show(): View
    {
        $user = auth()->user();

        $pendingAppeal = $user->appeals()
            ->where('status', AppealStatus::Pending->value)
            ->latest()
            ->first();

        $lastDecidedAppeal = $pendingAppeal ? null : $user->appeals()
            ->where('status', '!=', AppealStatus::Pending->value)
            ->latest('reviewed_at')
            ->first();

        // A felfüggesztés alatti számlázási tájékoztatóhoz, és hogy a törvényi elállás elérhető-e.
        // A betöltött relációból: a lenti eligibleSubscription() (Cashier
        // subscription()) ugyanezt a gyűjteményt használja, nem kérdez újra.
        $hasSubscription = $user->subscriptions->contains(fn ($subscription) => $subscription->valid());
        $canWithdraw = app(WithdrawalRequestService::class)->eligibleSubscription($user) !== null;

        return view('appeal.show', compact('user', 'pendingAppeal', 'lastDecidedAppeal', 'hasSubscription', 'canWithdraw'));
    }

    public function store(StoreAppealRequest $request): RedirectResponse
    {
        $user = auth()->user();

        if ($user->appeals()->where('status', AppealStatus::Pending->value)->exists()) {
            return back()->with('error', __('appeal.already_pending'));
        }

        $validated = $request->validated();

        $appeal = UserReportAppeal::create([
            'user_id' => $user->id,
            'user_report_id' => $user->suspended_by_report_id,
            'message' => $validated['message'],
        ]);

        // Dupla kattintás / két fül: az ellenőrzés és a beszúrás között a másik kérés
        // is beírhatott egyet (részleges egyedi index nincs) - a legkorábbi marad.
        UserReportAppeal::where('user_id', $user->id)
            ->where('status', AppealStatus::Pending->value)
            ->where('id', '>', $appeal->id)
            ->delete();
        $earlier = UserReportAppeal::where('user_id', $user->id)
            ->where('status', AppealStatus::Pending->value)
            ->where('id', '<', $appeal->id)
            ->exists();
        if ($earlier) {
            $appeal->delete();
        }

        return back()->with('success', __('appeal.submitted'));
    }
}
