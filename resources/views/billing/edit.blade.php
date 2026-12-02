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

                        <div class="row mb-3">
                            <x-input-label for="name" class="col-md-4 col-form-label text-md-end" required>{{ __('billing.name_label') }}</x-input-label>
                            <div class="col-md-6">
                                <input id="name" type="text" class="form-control @error('name') is-invalid @enderror"
                                       name="name" value="{{ old('name', $billingAccount?->name ?? '') }}" required autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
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
    })();
</script>
@endpush
