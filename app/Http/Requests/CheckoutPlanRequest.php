<?php

namespace App\Http\Requests;

use App\Contracts\PurchasablePlan;
use App\Services\WithdrawalRefundService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Közös alap az előfizetés-checkout kéréseihez (lásd CheckoutSubscriptionRequest
 * és CheckoutEventInviteSubscriptionRequest): a leszármazott dönti el, melyik
 * csomag-enumra (és melyik "intent"-re) vonatkozik. A hibák az intent nevű hibacsomagba kerülnek,
 * mert a két csomag-létra külön panelje külön mutatja őket (lásd
 * payment/partials/checkout-panel.blade.php).
 */
abstract class CheckoutPlanRequest extends FormRequest
{
    private ?bool $requiresConsent = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $planClass = $this->planClass();

        return [
            'plan' => ['required', Rule::in(array_map(fn (PurchasablePlan $plan) => $plan->value, $planClass::purchasable()))],
            'immediate_performance' => $this->requiresImmediatePerformanceConsent() ? ['accepted'] : ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'immediate_performance.accepted' => __('payment.checkout.consent_required'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->intentType();
    }

    /**
     * @return class-string<PurchasablePlan>
     */
    abstract public function planClass(): string;

    /**
     * A BillingController::update()-nek szól: ha a checkout a hiányos
     * számlázási cím miatt megszakad, ebből tudja, melyik konkrét
     * checkout-metódust hívja vissza a cím elmentése után. SZÁNDÉKOSAN nem
     * ugyanaz, mint a planClass()::subscriptionType() Cashier-típusa.
     */
    abstract public function intentType(): string;

    /**
     * Az "azonnali teljesítés" kérése a checkbox-os módban kötelező.
     */
    public function requiresImmediatePerformanceConsent(): bool
    {
        return $this->requiresConsent ??= app(WithdrawalRefundService::class)->requiresImmediatePerformanceConsent($this->user());
    }
}
