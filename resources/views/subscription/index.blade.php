@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('subscription.title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card mb-4">
                <i class="bi bi-heart admin-dash-card-icon"></i>
                <div class="card-header">{{ __('subscription.match_plan_title') }}</div>
                <div class="card-body">
                    <p>
                        {{ __('subscription.current_plan') }}: <strong>{{ $currentPlan->label() }}</strong>
                        @if ($currentPlanPrice)
                            <span class="text-muted">({{ $currentPlanPrice }} / {{ __('payment.per_month') }})</span>
                        @endif
                        @if ($onGracePeriod)
                            <span class="badge bg-warning text-dark">
                                {{ __('subscription.grace_period_badge', ['date' => $subscription->ends_at->format('Y.m.d.')]) }}
                            </span>
                        @endif
                    </p>

                    @unless ($hasActiveSubscription)
                        <p class="text-muted">{{ __('subscription.no_subscription_intro') }}</p>
                    @endunless

                    @if ($recentWithdrawal)
                        <div class="alert alert-info small" role="status">
                            {{ __('subscription.withdrawal_status_'.$recentWithdrawal->status->value, ['date' => $recentWithdrawal->requested_at->format('Y.m.d. H:i')]) }}
                        </div>
                    @endif

                    {{-- Minden művelet külön sorban: bal oldalt a gomb (fix szélességű oszlop),
                         mellette a hozzá tartozó leírás - így a szövegek egy vonalból indulnak.
                         Ami most nem használható, az letiltva jelenik meg, az okával. --}}
                    <div class="subscription-actions">
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-12 col-md-4"><a href="{{ route('payment.choose') }}" class="btn btn-outline-primary w-100">{{ __('subscription.change_plan_button') }}</a></div>
                            <div class="col-12 col-md-8 text-muted small">{{ __('subscription.change_plan_hint') }}</div>
                        </div>

                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-12 col-md-4">
                                @if ($hasStripeId)
                                    <a href="{{ route('subscription.portal') }}" class="btn btn-outline-secondary w-100" data-turbo="false">{{ __('subscription.manage_payment_method_button') }}</a>
                                @else
                                    <button type="button" class="btn btn-outline-secondary w-100" disabled>{{ __('subscription.manage_payment_method_button') }}</button>
                                @endif
                            </div>
                            <div class="col-12 col-md-8 text-muted small">{{ $hasStripeId ? __('subscription.manage_payment_method_hint') : __('subscription.no_payment_yet') }}</div>
                        </div>

                        @php($canCancel = $hasActiveSubscription && ! $onGracePeriod)
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-12 col-md-4">
                                @if ($canCancel)
                                    <form method="POST" action="{{ route('subscription.cancel') }}" onsubmit="return confirm(@js(__('subscription.cancel_confirm')));">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger w-100">{{ __('subscription.cancel_button') }}</button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-outline-danger w-100" disabled>{{ __('subscription.cancel_button') }}</button>
                                @endif
                            </div>
                            <div class="col-12 col-md-8 text-muted small">
                                @if ($canCancel)
                                    {{ __('subscription.cancel_button_hint') }}
                                @elseif ($onGracePeriod)
                                    {{ __('subscription.already_cancelled_grace', ['date' => $subscription->ends_at->format('Y.m.d.')]) }}
                                @else
                                    {{ __('subscription.no_active_subscription') }}
                                @endif
                            </div>
                        </div>

                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-12 col-md-4">
                                @if ($canCancel)
                                    <form method="POST" action="{{ route('subscription.refund') }}" onsubmit="return confirm(@js(__('subscription.refund_confirm')));">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary w-100">{{ __('subscription.refund_button') }}</button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-outline-secondary w-100" disabled>{{ __('subscription.refund_button') }}</button>
                                @endif
                            </div>
                            <div class="col-12 col-md-8 text-muted small">{{ $canCancel ? __('subscription.refund_button_hint') : __('subscription.no_active_subscription_refund') }}</div>
                        </div>

                        @if ($withdrawableSubscription)
                            <div class="row g-2 align-items-center">
                                <div class="col-12 col-md-4"><a href="{{ route('subscription.withdrawal.show') }}" class="btn btn-danger w-100">{{ __('subscription.withdrawal_button') }}</a></div>
                                <div class="col-12 col-md-8 text-muted small">{{ __('subscription.withdrawal_hint', ['date' => $withdrawalDeadline->format('Y.m.d.')]) }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @if ($showEventInvites)
            <div class="card admin-dash-card">
                <i class="bi bi-qr-code admin-dash-card-icon"></i>
                <div class="card-header">{{ __('payment.event_invites.title') }}</div>
                <div class="card-body">
                    <p>
                        {{ __('subscription.current_plan') }}: <strong>{{ $currentEventInvitePlan->label() }}</strong>
                        @if ($currentEventInvitePlanPrice)
                            <span class="text-muted">({{ $currentEventInvitePlanPrice }} / {{ __('payment.per_month') }})</span>
                        @endif
                        @if ($onEventInviteGracePeriod)
                            <span class="badge bg-warning text-dark">
                                {{ __('subscription.grace_period_badge', ['date' => $eventInviteSubscription->ends_at->format('Y.m.d.')]) }}
                            </span>
                        @endif
                    </p>

                    @unless ($hasActiveEventInviteSubscription)
                        <p class="text-muted">{{ __('subscription.no_event_invite_subscription_intro') }}</p>
                    @endunless

                    <div class="subscription-actions">
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-12 col-md-4"><a href="{{ route('payment.choose') }}" class="btn btn-outline-primary w-100">{{ __('subscription.change_plan_button') }}</a></div>
                            <div class="col-12 col-md-8 text-muted small">{{ __('subscription.change_plan_hint') }}</div>
                        </div>

                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-md-4">
                                @if ($hasActiveEventInviteSubscription)
                                    <a href="{{ route('subscription.portal') }}" class="btn btn-outline-secondary w-100" data-turbo="false">{{ __('subscription.manage_payment_method_button') }}</a>
                                @else
                                    <button type="button" class="btn btn-outline-secondary w-100" disabled>{{ __('subscription.manage_payment_method_button') }}</button>
                                @endif
                            </div>
                            <div class="col-12 col-md-8 text-muted small">{{ $hasActiveEventInviteSubscription ? __('subscription.event_invite_manage_hint') : __('subscription.no_event_invite_subscription_intro') }}</div>
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
