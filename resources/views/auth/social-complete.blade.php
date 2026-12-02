@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.social_complete.heading')" :description="__('auth.social_complete.intro', ['provider' => ucfirst($pending['provider'])])">
        <x-slot:aside>
            <x-form-note tone="safe" icon="shield-check" :title="__('auth.form_aside.social_title')">
                {{ __('auth.form_aside.social_text') }}
            </x-form-note>

            <x-form-note icon="person" :title="__('common.name')">
                {{ __('auth.form_aside.name_text') }}
            </x-form-note>

            <x-form-note icon="cake2" :title="__('auth.form_aside.birthdate_title')">
                {{ __('auth.form_aside.birthdate_text') }}
            </x-form-note>

            @unless ($pending['email'])
                <x-form-note tone="safe" icon="envelope-check" :title="__('common.email')">
                    {{ __('auth.form_aside.social_missing_email_text', ['provider' => ucfirst($pending['provider'])]) }}
                    {{ __('auth.form_aside.email_text') }}
                </x-form-note>
            @endunless
        </x-slot:aside>

        <div class="mb-4">
            <label for="social-complete-country" class="form-label fw-semibold mb-1">{{ __('legal-compliance.register_country_label') }}</label>
            <select
                id="social-complete-country"
                name="country_code"
                class="form-control @error('country_code') is-invalid @enderror"
                aria-describedby="social-complete-country-hint @error('country_code') country_code-error @enderror"
                onchange="window.document.location.href='{{ route('social.complete') }}?country_code=' + this.value;"
            >
                @foreach ($countryCodes as $countryCode)
                    <option value="{{ $countryCode }}" @if($countryCode === $selectedCountryCode) selected @endif>
                        {{ \App\Support\Localization::countryName($countryCode) }}
                    </option>
                @endforeach
            </select>
            <x-field-error field="country_code" />
            <div id="social-complete-country-hint" class="form-text mt-1">{{ __('auth.form_aside.social_country_hint') }}</div>
        </div>

        <form method="POST" action="{{ route('social.complete.store') }}">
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
                @if ($pending['email'])
                    <label for="social-complete-email" class="form-label">{{ __('common.email') }}</label>
                    <input id="social-complete-email" type="email" class="form-control" value="{{ $pending['email'] }}" readonly disabled>
                    <x-field-error field="email" />
                @else
                    <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                    <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    <x-field-error field="email" />
                @endif
            </div>

            <div class="mb-3">
                <x-checkboxes />
            </div>

            <input type="hidden" name="country_code" value="{{ $selectedCountryCode }}">

            <button type="submit" class="btn btn-primary w-100">
                {{ __('auth.social_complete.heading') }}
            </button>
        </form>

        <x-data-processing-notice method="social" />
    </x-form-section>
</div>
@endsection
