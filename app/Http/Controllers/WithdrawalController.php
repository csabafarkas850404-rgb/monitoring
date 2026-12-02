<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionPlan;
use App\Services\WithdrawalRefundService;
use App\Services\WithdrawalRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Az Előfizetés oldal "Elállok" gombja: megerősítő oldal, majd az elállási
 * nyilatkozat beadása - lásd WithdrawalRequestService. Két lépés (a gomb egy
 * megerősítő oldalra visz), hogy véletlen kattintás ne szüntesse meg az előfizetést.
 */
class WithdrawalController extends Controller
{
    public function show(WithdrawalRequestService $withdrawals, WithdrawalRefundService $refunds): Response|RedirectResponse
    {
        $user = auth()->user();
        $subscription = $withdrawals->eligibleSubscription($user);

        if ($subscription === null) {
            return $this->notAvailable();
        }

        return response()->view('subscription.withdrawal', [
            'plan' => SubscriptionPlan::forUser($user),
            'automaticRefund' => $refunds->shouldRefundAutomatically($user),
            'prorated' => $refunds->immediatePerformanceAcknowledged($user, $subscription->stripe_id),
            'contractStartedAt' => $subscription->created_at,
            'deadline' => $withdrawals->deadline($subscription),
            'backUrl' => $this->backUrl(),
        ]);
    }

    public function store(WithdrawalRequestService $withdrawals): RedirectResponse
    {
        $user = auth()->user();
        $subscription = $withdrawals->eligibleSubscription($user);

        if ($subscription === null) {
            return $this->notAvailable();
        }

        $request = $withdrawals->submit($user, $subscription);

        return redirect($this->backUrl())->with(
            'success',
            __($request->isPending() ? 'subscription.withdrawal_received' : 'subscription.withdrawal_received_refunded')
        );
    }

    private function notAvailable(): RedirectResponse
    {
        return redirect($this->backUrl())->with('info', __('subscription.withdrawal_not_available'));
    }

    /**
     * A felfüggesztett user az Előfizetés oldalt nem éri el (a fellebbezésre irányítanánk, és az
     * üzenet elveszne), ezért neki a fellebbezési oldalra térünk vissza.
     */
    private function backUrl(): string
    {
        return auth()->user()->suspended_at ? route('appeal.show') : route('subscription.index');
    }
}
