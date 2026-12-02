@extends('layouts.app')

@php
    $currentPlan = \App\Enums\SubscriptionPlan::forUser(auth()->user());
    $currentEventInvitePlan = $eventInvitesEnabled ? \App\Enums\EventInvitePlan::forUser(auth()->user()) : null;
    // A két csomag-létra (SubscriptionPlan/EventInvitePlan) ugyanazokat a
    // szint-értékeket ("free"/"standard"/"premium"/"platinum") használja,
    // ezért egy közös ikon-térképpel is kiszolgálhatók.
    $planIcons = [
        'free' => 'bi-gift',
        'standard' => 'bi-star',
        'premium' => 'bi-star-fill',
        'platinum' => 'bi-gem',
    ];
@endphp

@section('content')
<div class="container" id="payment-choose-app">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => __('payment.subscription')])

            {{-- Valós termék/ár nélkül alapból rejtett - lásd config('services.stripe.one_time_payment_enabled'). --}}
            @if($oneTimePaymentEnabled)
            <div class="card admin-dash-card mb-4">
                <i class="bi bi-credit-card admin-dash-card-icon"></i>
                <div class="card-header">
                    {{ __('payment.title') }}
                </div>

                <div class="card-body">
                    <p>{{ __('payment.choose_method') }}</p>

                    {{-- data-turbo="false": ez a form egy külső (Stripe Checkout) redirectet
                         eredményez (lásd PaymentController::checkoutOneTime() ->
                         $checkout->redirect()) - a Turbo Drive-nak (resources/js/app.js) a
                         böngésző NATÍV form-submitját kell futtatnia, ne a saját
                         fetch-alapú, same-origin navigációra optimalizált mechanizmusát. --}}
                    <form method="POST" action="{{ route('payment.checkout.one-time') }}" data-turbo="false">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ __('payment.one_time_payment') }}</button>
                    </form>
                </div>
            </div>
            @endif

            <div class="card admin-dash-card">
                <i class="bi bi-star admin-dash-card-icon"></i>
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    {{ __('payment.subscription') }}
                    <a href="{{ route('subscription.index') }}" class="small">{{ __('payment.manage_subscription_link') }}</a>
                </div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('payment.subscription_billing_note') }}</p>
                    <p>
                        {{ __('payment.current_plan') }} <strong>{{ $currentPlan->label() }}</strong>
                    </p>

                    <div class="row row-cols-1 row-cols-md-4 g-4">
                        @foreach (\App\Enums\SubscriptionPlan::cases() as $plan)
                            @php
                                $isCurrent = $plan === $currentPlan;
                                $isDowngrade = !$plan->isHigherTierThan($currentPlan);
                            @endphp
                            <div class="col">
                                <div class="card h-100 {{ $isCurrent ? 'border-primary shadow-sm' : '' }}">
                                    @if($plan->isRecommended())
                                        {{-- Abszolút pozícionálva (nem a flex-column folyamban), hogy a
                                             jelenléte/hiánya NE mozdítsa el a többi kártya (ár, limit-
                                             szöveg, gomb) vertikális pozícióját - lásd a többi kártyát,
                                             amiknél ez a span egyáltalán nincs a DOM-ban. --}}
                                        <span class="badge bg-warning text-dark position-absolute top-0 end-0 m-2">{{ __('payment.recommended_badge') }}</span>
                                    @endif
                                    <div class="card-body d-flex flex-column text-center">
                                        <i class="bi {{ $planIcons[$plan->value] }} fs-1 text-primary mb-2"></i>
                                        <h5 class="card-title">{{ $plan->label() }}</h5>
                                        @if($planPrices[$plan->value] ?? null)
                                            <p class="fs-4 fw-bold mb-1">
                                                {{ $planPrices[$plan->value] }}
                                                <span class="fs-6 text-muted fw-normal">/ {{ __('payment.per_month') }}</span>
                                            </p>
                                        @elseif($plan === \App\Enums\SubscriptionPlan::Free)
                                            <p class="fs-4 fw-bold mb-1">{{ __('payment.free_label') }}</p>
                                        @endif
                                        <p class="flex-grow-1 text-muted">
                                            {{ $plan->monthlyLikeLimit()
                                                ? __('payment.plans.like_limit', ['count' => $plan->monthlyLikeLimit()])
                                                : __('payment.plans.like_limit_unlimited') }}
                                        </p>
                                        @if ($isCurrent)
                                            <span class="badge bg-primary mb-2">{{ __('payment.current_plan_badge') }}</span>
                                        @endif
                                        {{-- A "Csomag kiválasztása" nem indít fizetést: a rádiógomb a lenti "Fizetés indítása"
                                             szekció űrlapjához tartozik (form attribútum), lásd checkout-panel.blade.php. --}}
                                        <input type="radio" class="btn-check" name="plan" id="plan-subscription-{{ $plan->value }}" value="{{ $plan->value }}" form="checkout-subscription"
                                               data-plan-label="{{ $plan->label() }}" data-plan-price="{{ $planPrices[$plan->value] ?? '' }}"
                                               @disabled($isDowngrade) @checked(old('plan') === $plan->value && $errors->getBag('subscription')->isNotEmpty())>
                                        <label for="plan-subscription-{{ $plan->value }}" class="btn {{ $isCurrent ? 'btn-primary' : 'btn-outline-primary' }} w-100">
                                            {{ __('payment.select_plan_button') }}
                                        </label>
                                        @if ($isDowngrade && !$isCurrent)
                                            <p class="text-muted mt-2 mb-0" style="font-size: .8rem;">{{ __('payment.downgrade_hint') }}</p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @include('payment.partials.checkout-panel', ['formId' => 'checkout-subscription', 'action' => route('payment.checkout.subscription'), 'bag' => 'subscription'])
                </div>
            </div>

            @if ($eventInvitesEnabled)
            <div class="card admin-dash-card mt-4">
                <i class="bi bi-calendar-event admin-dash-card-icon"></i>
                <div class="card-header">
                    {{ __('payment.event_invites.title') }}
                </div>
                <div class="card-body">
                    <p class="text-muted">{{ __('payment.event_invites.intro') }}</p>
                    <p>
                        {{ __('payment.current_plan') }} <strong>{{ $currentEventInvitePlan->label() }}</strong>
                    </p>
                    <p class="text-muted small">
                        {{ __('payment.event_invites.usage_sent', ['today' => $eventInviteUsage['sent_today'], 'month' => $eventInviteUsage['sent_this_month']]) }}
                        &middot;
                        {{ __('payment.event_invites.usage_received', ['today' => $eventInviteUsage['received_today'], 'month' => $eventInviteUsage['received_this_month']]) }}
                    </p>

                    <div class="row row-cols-1 row-cols-md-4 g-4">
                        @foreach (\App\Enums\EventInvitePlan::cases() as $plan)
                            @php
                                $isCurrent = $plan === $currentEventInvitePlan;
                                $isDowngrade = !$plan->isHigherTierThan($currentEventInvitePlan);
                            @endphp
                            <div class="col">
                                <div class="card h-100 {{ $isCurrent ? 'border-primary shadow-sm' : '' }}">
                                    @if($plan->isRecommended())
                                        {{-- Lásd a match-csomagok kártyáinál lévő ugyanezen span
                                             docblockját - abszolút pozícionálva, nem a flow-ban. --}}
                                        <span class="badge bg-warning text-dark position-absolute top-0 end-0 m-2">{{ __('payment.recommended_badge') }}</span>
                                    @endif
                                    <div class="card-body d-flex flex-column text-center">
                                        <i class="bi {{ $planIcons[$plan->value] }} fs-1 text-primary mb-2"></i>
                                        <h5 class="card-title">{{ $plan->label() }}</h5>
                                        @if($eventInvitePlanPrices[$plan->value] ?? null)
                                            <p class="fs-4 fw-bold mb-1">
                                                {{ $eventInvitePlanPrices[$plan->value] }}
                                                <span class="fs-6 text-muted fw-normal">/ {{ __('payment.per_month') }}</span>
                                            </p>
                                        @elseif($plan === \App\Enums\EventInvitePlan::Free)
                                            <p class="fs-4 fw-bold mb-1">{{ __('payment.free_label') }}</p>
                                        @endif
                                        <p class="flex-grow-1 text-muted">
                                            {{ $plan->monthlyInviteLimit()
                                                ? __('payment.event_invites.invite_limit', ['count' => $plan->monthlyInviteLimit()])
                                                : __('payment.event_invites.invite_limit_unlimited') }}
                                            <br>
                                            {{ __('payment.event_invites.daily_invite_limit', ['count' => $plan->dailyInviteLimit()]) }}
                                        </p>
                                        @if ($isCurrent)
                                            <span class="badge bg-primary mb-2">{{ __('payment.current_plan_badge') }}</span>
                                        @endif
                                        {{-- A "Csomag kiválasztása" nem indít fizetést: a rádiógomb a lenti "Fizetés indítása"
                                             szekció űrlapjához tartozik (form attribútum), lásd checkout-panel.blade.php. --}}
                                        <input type="radio" class="btn-check" name="plan" id="plan-event_invite_subscription-{{ $plan->value }}" value="{{ $plan->value }}" form="checkout-event_invite_subscription"
                                               data-plan-label="{{ $plan->label() }}" data-plan-price="{{ $eventInvitePlanPrices[$plan->value] ?? '' }}"
                                               @disabled($isDowngrade) @checked(old('plan') === $plan->value && $errors->getBag('event_invite_subscription')->isNotEmpty())>
                                        <label for="plan-event_invite_subscription-{{ $plan->value }}" class="btn {{ $isCurrent ? 'btn-primary' : 'btn-outline-primary' }} w-100">
                                            {{ __('payment.select_plan_button') }}
                                        </label>
                                        @if ($isDowngrade && !$isCurrent)
                                            <p class="text-muted mt-2 mb-0" style="font-size: .8rem;">{{ __('payment.downgrade_hint') }}</p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @include('payment.partials.checkout-panel', ['formId' => 'checkout-event_invite_subscription', 'action' => route('payment.checkout.event-invite-subscription'), 'bag' => 'event_invite_subscription'])
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/payment-choose.js'])
@endpush
