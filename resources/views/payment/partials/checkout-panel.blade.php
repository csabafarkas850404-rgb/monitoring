{{--
    A csomag-létra "Fizetés indítása" szekciója (payment/choose.blade.php). Amíg nincs
    csomag kiválasztva, inaktív (a fieldset disabled); a csomag-kártyák rádiógombjai a
    `form` attribútummal tartoznak ehhez az űrlaphoz, a bekapcsolást a
    resources/js/payment-choose.js végzi.

    $formId       - az űrlap id-ja (a rádiógombok form="..." attribútuma erre mutat)
    $action       - a checkout route URL-je
    $bag          - a hibacsomag neve (PaymentController::checkoutPlan() $intentType-ja)
    $requiresConsent - WithdrawalRefundService::requiresImmediatePerformanceConsent(): igaz, ha a
                    usert az elállás megilleti - ilyenkor az ÁSZF-módtól függetlenül kötelező checkbox
                    kell (kifejezett kérés), másnak nincs mit kérni
--}}
@php($consentError = $errors->getBag($bag)->first('immediate_performance'))

<form id="{{ $formId }}" method="POST" action="{{ $action }}" class="checkout-panel mt-4" data-checkout-panel data-turbo="false">
    @csrf

    <fieldset disabled data-checkout-fieldset>
        <legend class="checkout-panel__title">
            <i class="bi bi-credit-card" aria-hidden="true"></i> {{ __('payment.checkout.title') }}
        </legend>

        <p class="checkout-panel__empty text-muted mb-0" data-checkout-empty>{{ __('payment.checkout.pick_plan_hint') }}</p>

        <div data-checkout-body hidden>
            <p class="checkout-panel__selected">
                {{ __('payment.checkout.selected_plan') }}:
                <strong data-checkout-plan></strong>
                <span class="text-muted" data-checkout-price></span>
            </p>

            @if ($requiresConsent)
                <div class="form-check p-3 mb-3 border rounded @if ($consentError) border-danger @endif">
                    <input class="form-check-input @if ($consentError) is-invalid @endif" type="checkbox" name="immediate_performance" value="1" id="{{ $formId }}-consent" data-checkout-consent style="transform: scale(1.3);" @if ($consentError) aria-invalid="true" aria-describedby="{{ $formId }}-consent-error" @endif>
                    <label class="form-check-label" for="{{ $formId }}-consent">
                        <span class="text-danger-emphasis" aria-hidden="true">* </span>{{ __('payment.checkout.consent_checkbox', ['days' => $withdrawalWindowDays]) }}
                    </label>
                    @if ($consentError)
                        <div id="{{ $formId }}-consent-error" class="invalid-feedback d-block" role="alert">{{ $consentError }}</div>
                    @endif
                </div>
            @endif

            <button type="submit" class="btn btn-primary" data-checkout-submit disabled>{{ __('payment.checkout.start_button') }}</button>
        </div>
    </fieldset>
</form>
