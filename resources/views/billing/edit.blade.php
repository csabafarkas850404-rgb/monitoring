@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('billing.title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-receipt admin-dash-card-icon"></i>
                <div class="card-header d-flex justify-content-between align-items-center">
                    {{ __('billing.title') }}
                    <a href="{{ route('billing.invoices') }}" class="btn btn-sm btn-outline-secondary">{{ __('billing.my_invoices') }}</a>
                </div>

                <div class="card-body">
                    <p class="text-muted">
                        {{ __('billing.edit_description') }}
                    </p>

                    {{-- data-turbo="false": ha a user egy checkout közben került ide
                         (hiányos számlázási cím), a mentés után a BillingController::update()
                         azonnal folytatja a checkoutot, ami egy külső (Stripe Checkout)
                         redirect - lásd payment/choose.blade.php ugyanerről. Turbo Drive
                         alatt ez a redirect elakadna, a user újra rákattintana a csomagra,
                         és egy második, árva "pending" fizetési rekord keletkezne. --}}
                    <form method="POST" action="{{ route('billing.update') }}" data-turbo="false">
                        @csrf

                        <x-required-note />

                        @php
                            $selectedType = old('customer_type', $billingAccount?->customer_type?->value ?? $defaultCustomerType);
                        @endphp
                        <fieldset class="row mb-3">
                            <legend class="col-md-4 col-form-label text-md-end fs-6 fw-normal">{{ __('billing.customer_type_label') }}</legend>
                            <div class="col-md-6 pt-2">
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="customer_type" id="customer_type_individual" value="individual" @checked($selectedType !== 'company')>
                                    <label class="form-check-label" for="customer_type_individual">{{ __('billing.customer_type_individual') }}</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="customer_type" id="customer_type_company" value="company" @checked($selectedType === 'company')>
                                    <label class="form-check-label" for="customer_type_company">{{ __('billing.customer_type_company') }}</label>
                                </div>
                            </div>
                        </fieldset>

                        <div class="row mb-3">
                            <x-input-label for="name" class="col-md-4 col-form-label text-md-end" required><span id="name-label" data-individual="{{ __('billing.name_label_individual') }}" data-company="{{ __('billing.name_label_company') }}">{{ $selectedType === 'company' ? __('billing.name_label_company') : __('billing.name_label_individual') }}</span></x-input-label>
                            <div class="col-md-6">
                                <input id="name" type="text" class="form-control @error('name') is-invalid @enderror"
                                       name="name" value="{{ old('name', $billingAccount?->name ?? $defaultName) }}" required autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                                <x-field-error field="name" />
                            </div>
                        </div>

                        <div class="row mb-3">
                            <label for="email" class="col-md-4 col-form-label text-md-end">{{ __('billing.email_label') }}</label>
                            <div class="col-md-6">
                                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror"
                                       name="email" value="{{ old('email', $billingAccount?->email ?? auth()->user()->email) }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                                <x-field-error field="email" />
                            </div>
                        </div>

                        <hr>

                        <div class="row mb-3">
                            <x-input-label for="country_code" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.country_label') }}</x-input-label>
                            <div class="col-md-3">
                                @php
                                    $selectedCountryCode = old('country_code', $billingAccount?->billing_address?->countryCode ?? 'HU');
                                @endphp
                                <select id="country_code" class="form-select @error('country_code') is-invalid @enderror"
                                        name="country_code" required @error('country_code') aria-invalid="true" aria-describedby="country_code-error" @enderror>
                                    @foreach ($countryCodes as $countryCode)
                                        <option value="{{ $countryCode }}" @selected($countryCode === $selectedCountryCode)>
                                            {{ \App\Support\Localization::countryName($countryCode) }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-field-error field="country_code" />
                            </div>
                        </div>

                        <div class="row mb-3" id="tax-number-row" @if ($selectedType !== 'company') hidden @endif>
                            <x-input-label for="tax_number" class="col-md-4 col-form-label text-md-end"><span id="tax-number-label">{{ __('billing.tax_number_label') }}</span></x-input-label>
                            <div class="col-md-6">
                                <input id="tax_number" type="text" class="form-control @error('tax_number') is-invalid @enderror" name="tax_number" maxlength="32" autocomplete="off"
                                       value="{{ old('tax_number', $billingAccount?->tax_number ?? '') }}" aria-describedby="tax-number-help @error('tax_number') tax_number-error @enderror" @error('tax_number') aria-invalid="true" @enderror
                                       data-help-hu="{{ __('billing.tax_number_help_hu') }}" data-help-eu="{{ __('billing.tax_number_help_eu') }}" data-help-us="{{ __('billing.tax_number_help_us') }}" data-help-au="{{ __('billing.tax_number_help_au') }}" data-help-other="{{ __('billing.tax_number_help_other') }}">
                                <x-field-error field="tax_number" />
                                <div id="tax-number-help" class="form-text"></div>
                                @if ($billingAccount?->isReverseCharge())
                                    <div class="form-text text-success"><i class="bi bi-patch-check" aria-hidden="true"></i> {{ __('billing.tax_number.verified_hint') }}</div>
                                @endif
                            </div>
                        </div>

                        <div class="row mb-3" id="state-row" hidden>
                            <x-input-label for="state" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.state_label') }}</x-input-label>
                            <div class="col-md-3">
                                @php
                                    $selectedState = old('state', $billingAccount?->billing_address?->state ?? '');
                                @endphp
                                <select id="state" class="form-select @error('state') is-invalid @enderror" name="state" disabled
                                        @error('state') aria-invalid="true" aria-describedby="state-error" @enderror>
                                    <option value="">{{ __('billing.state_placeholder') }}</option>
                                    @foreach ($usStates as $stateCode => $stateName)
                                        <option value="{{ $stateCode }}" @selected($stateCode === $selectedState)>{{ $stateName }}</option>
                                    @endforeach
                                </select>
                                <x-field-error field="state" />
                            </div>
                        </div>

                        <div class="row mb-3">
                            <x-input-label for="post_code" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.post_code_label') }}</x-input-label>
                            <div class="col-md-3">
                                <input id="post_code" type="text" class="form-control @error('post_code') is-invalid @enderror"
                                       name="post_code" value="{{ old('post_code', $billingAccount?->billing_address?->postCode ?? '') }}" required @error('post_code') aria-invalid="true" aria-describedby="post_code-error" @enderror>
                                <x-field-error field="post_code" />
                            </div>
                        </div>

                        <div class="row mb-3">
                            <x-input-label for="city" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.city_label') }}</x-input-label>
                            <div class="col-md-6">
                                <input id="city" type="text" class="form-control @error('city') is-invalid @enderror"
                                       name="city" value="{{ old('city', $billingAccount?->billing_address?->city ?? '') }}" required @error('city') aria-invalid="true" aria-describedby="city-error" @enderror>
                                <x-field-error field="city" />
                            </div>
                        </div>

                        <div class="row mb-3">
                            <x-input-label for="address_line" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.address_line_label') }}</x-input-label>
                            <div class="col-md-6">
                                <input id="address_line" type="text" class="form-control @error('address_line') is-invalid @enderror"
                                       name="address_line" value="{{ old('address_line', $billingAccount?->billing_address?->addressLine ?? '') }}" required @error('address_line') aria-invalid="true" aria-describedby="address_line-error" @enderror>
                                <x-field-error field="address_line" />
                            </div>
                        </div>

                        <div class="row mb-0">
                            <div class="col-md-6 offset-md-4 d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary">{{ __('billing.save_button') }}</button>
                                <a href="{{ route('payment.choose') }}" class="btn btn-outline-secondary">{{ __('billing.back_to_payment') }}</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var countrySelect = document.getElementById('country_code');
        var stateRow = document.getElementById('state-row');
        var stateSelect = document.getElementById('state');

        function toggleStateField() {
            var isUs = countrySelect.value === 'US';
            stateRow.hidden = ! isUs;
            stateSelect.disabled = ! isUs;
            stateSelect.required = isUs;
        }

        countrySelect.addEventListener('change', toggleStateField);
        toggleStateField();

        // Magánszemély / cég: a cégnév és az adóazonosító mező, és az ország szerinti súgó.
        var euCountries = {!! json_encode(config('invoicing.eu_member_states')) !!};
        var typeRadios = document.querySelectorAll('input[name="customer_type"]');
        var taxRow = document.getElementById('tax-number-row');
        var taxInput = document.getElementById('tax_number');
        var taxHelp = document.getElementById('tax-number-help');
        var nameLabel = document.getElementById('name-label');

        function updateCompanyFields() {
            var isCompany = document.getElementById('customer_type_company').checked;
            var country = countrySelect.value;
            var kind = country === 'HU' ? 'hu' : (country === 'US' ? 'us' : (country === 'AU' ? 'au' : (euCountries.indexOf(country) !== -1 ? 'eu' : 'other')));

            taxRow.hidden = ! isCompany;
            taxInput.required = isCompany && country === 'HU';
            taxHelp.textContent = taxInput.getAttribute('data-help-' + kind);
            nameLabel.textContent = nameLabel.getAttribute(isCompany ? 'data-company' : 'data-individual');
        }

        typeRadios.forEach(function (radio) { radio.addEventListener('change', updateCompanyFields); });
        countrySelect.addEventListener('change', updateCompanyFields);
        updateCompanyFields();
    })();
</script>
@endpush
