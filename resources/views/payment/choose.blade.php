@extends('layouts.app')

@php
    $currentPlan = \App\Enums\SubscriptionPlan::forUser(auth()->user());
    // A csomag-szintek ("free"/"standard"/"premium"/"platinum") ikon-térképe.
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
                                        {{-- Monitoring termék: a csomag funkció-listája a korlátokból (lásd components/monitoring/plan-features). --}}
                                        <x-monitoring.plan-features :plan="$plan" class="flex-grow-1 mb-3" />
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
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/payment-choose.js'])
@endpush
