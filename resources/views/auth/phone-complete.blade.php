@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.social_complete.heading')" :description="__('auth.phone_login.complete_intro', ['phone' => $maskedPhone])">
        <x-slot:aside>
            <x-form-note tone="safe" icon="shield-check" :title="__('auth.phone_login.aside_privacy_title')">
                {{ __('auth.phone_login.aside_privacy_text') }}
            </x-form-note>

            <x-form-note icon="person" :title="__('common.name')">
                {{ __('auth.form_aside.name_text') }}
            </x-form-note>

            <x-form-note icon="cake2" :title="__('auth.form_aside.birthdate_title')">
                {{ __('auth.form_aside.birthdate_text') }}
            </x-form-note>

            <x-form-note tone="safe" icon="envelope-check" :title="__('auth.phone_login.aside_email_title')">
                {{ __('auth.phone_login.aside_email_text') }}
            </x-form-note>
        </x-slot:aside>

        <div class="mb-4">
            <label for="phone-complete-country" class="form-label fw-semibold mb-1">{{ __('legal-compliance.register_country_label') }}</label>
            <select
                id="phone-complete-country"
                name="country_code"
                class="form-control @error('country_code') is-invalid @enderror"
                aria-describedby="phone-complete-country-hint @error('country_code') country_code-error @enderror"
                onchange="window.document.location.href='{{ route('phone.complete') }}?country_code=' + this.value;"
            >
                @foreach ($countryCodes as $countryCode)
                    <option value="{{ $countryCode }}" @if($countryCode === $selectedCountryCode) selected @endif>
                        {{ \App\Support\Localization::countryName($countryCode) }}
                    </option>
                @endforeach
            </select>
            <x-field-error field="country_code" />
            <div id="phone-complete-country-hint" class="form-text mt-1">{{ __('auth.form_aside.social_country_hint') }}</div>
        </div>

        <form method="POST" action="{{ route('phone.complete.store') }}">
            @csrf

            <x-required-note />

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <x-input-label for="name" class="form-label" required>{{ __('profile.name_label') }}</x-input-label>
                    <input id="name" type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required autocomplete="name" autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    <x-field-error field="name" />
                </div>

                <div class="col-md-6">
                    <x-input-label for="birthdate" class="form-label" required>{{ __('auth.birthdate') }}</x-input-label>
                    <input id="birthdate" type="date" class="form-control @error('birthdate') is-invalid @enderror" name="birthdate" value="{{ old('birthdate') }}" required @error('birthdate') aria-invalid="true" aria-describedby="birthdate-error" @enderror>
                    <x-field-error field="birthdate" />
                </div>
            </div>

            <div class="mb-3">
                <x-gender-radios />
            </div>

            <div class="mb-3">
                <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                <x-field-error field="email" />
            </div>

            <div class="mb-3">
                <x-checkboxes />
            </div>

            <input type="hidden" name="country_code" value="{{ $selectedCountryCode }}">

            <button type="submit" class="btn btn-primary w-100">
                {{ __('auth.social_complete.heading') }}
            </button>
        </form>

        <x-data-processing-notice method="sms" />
    </x-form-section>
</div>
@endsection
