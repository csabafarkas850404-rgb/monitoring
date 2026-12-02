@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $hasSocial = \App\Support\LoginMethods::hasSocial();
    @endphp

    <x-form-section :title="__('auth.Register')" :description="__('auth.form_aside.register_intro')">
        <x-slot:aside>
            @if ($hasSocial)
                <x-form-note tone="safe" icon="shield-check" :title="__('auth.form_aside.social_title')">
                    {{ __('auth.form_aside.social_text') }}
                </x-form-note>
            @endif

            <x-form-note tone="safe" icon="envelope-check" :title="__('common.email')">
                {{ __('auth.form_aside.email_text') }}
            </x-form-note>

            <x-form-note tone="safe" icon="lock" :title="__('auth.form_aside.password_title')">
                {{ __('auth.form_aside.password_text') }}
            </x-form-note>
        </x-slot:aside>

        @if ($hasSocial || \App\Support\LoginMethods::isEnabled('sms'))
            @include('auth.partials.social-buttons', ['withPhone' => true])

            <div class="form-divider">{{ __('auth.form_aside.or_email') }}</div>
        @endif

        {{-- Az ország (a jogi dokumentumok verziója) csak a jelszavas regisztrációra
             vonatkozik: a social és a telefonos folyamat a saját kiegészítő oldalán
             kérdezi újra. A választó <select>-je nem lehet a <form>-ban (a neve
             country_code, értékei URL-ek), ezért közvetlenül fölötte áll. --}}
        <div class="mb-4">
            <x-country-selector />
        </div>

        <form method="POST" action="{{ route('register') }}">
            @csrf

            <x-required-note />

            {{-- Honeypot (lásd App\Rules\Honeypot): valódi user sosem látja/tölti
                 ki, egy egyszerű bot-szkript viszont igen. --}}
            <div style="position: absolute; left: -9999px; top: -9999px;" aria-hidden="true">
                <label for="website">{{ __('auth.website_label') }}</label>
                <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="mb-3">
                <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                <x-field-error field="email" />
                @if (in_array($errors->first('email'), [__('auth.email_taken'), __('auth.email_taken_with_login_link')], true))
                    <div class="form-text">
                        <a href="{{ route('password.request') }}">{{ __('auth.email_taken_reset') }}</a>
                        @if (\App\Support\LoginMethods::isEnabled('email_link'))
                            &middot;
                            <a href="{{ route('login.link') }}">{{ __('auth.email_taken_login_link') }}</a>
                        @endif
                    </div>
                @endif
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <x-input-label for="password" class="form-label" required>{{ __('common.password') }}</x-input-label>
                    <x-password-input id="password" :class="$errors->has('password') ? 'is-invalid' : ''" name="password" required autocomplete="new-password" :aria-invalid="$errors->has('password') ? 'true' : null" :aria-describedby="$errors->has('password') ? 'password-requirements password-error' : 'password-requirements'" />
                    <x-field-error field="password" />
                </div>

                <div class="col-md-6">
                    <x-input-label for="password-confirm" class="form-label" required>{{ __('validation.attributes.password_confirmation') }}</x-input-label>
                    <x-password-input id="password-confirm" name="password_confirmation" required autocomplete="new-password" />
                </div>

                <div class="col-12 mt-1">
                    <div id="password-requirements" class="form-text mt-0">{{ __('auth.password_requirements_hint') }}</div>
                </div>
            </div>

            <div class="mb-3">
                <x-checkboxes :hide-implicit-notice="true" />
            </div>

            <input type="hidden" name="country_code" value="{{ app(\App\Services\LegalComplianceService::class)->getSelectedCountry() }}">
            <x-field-error field="country_code" class="mb-3" />

            <div class="mb-3">
                <x-turnstile />
            </div>

            <button type="submit" class="btn btn-primary w-100">
                {{ __('auth.Register') }}
            </button>
        </form>
    </x-form-section>
</div>
@endsection
