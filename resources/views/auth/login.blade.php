@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $hasSocial = \App\Support\LoginMethods::hasSocial();
    @endphp

    <x-form-section :title="__('auth.Login')" :description="__('auth.form_aside.login_intro')">
        <x-slot:aside>
            @if ($hasSocial)
                <x-form-note tone="safe" icon="shield-check" :title="__('auth.form_aside.social_title')">
                    {{ __('auth.form_aside.social_text') }}
                </x-form-note>
            @endif

            @if (\App\Support\LoginMethods::isEnabled('email_link'))
                <x-form-note tone="safe" icon="envelope" :title="__('auth.login_link.aside_no_password_title')">
                    {{ __('auth.login_link.aside_login_page_text') }}
                </x-form-note>
            @endif

            <x-form-note tone="safe" icon="laptop" :title="__('auth.remember_me')">
                {{ __('auth.form_aside.remember_text') }}
            </x-form-note>
        </x-slot:aside>

        @if ($hasSocial)
            @include('auth.partials.social-buttons')

            <div class="form-divider">{{ __('auth.form_aside.or_email') }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <x-required-note />

            <div class="mb-3">
                <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                <x-field-error field="email" />
            </div>

            <div class="mb-3">
                <x-input-label for="password" class="form-label" required>{{ __('common.password') }}</x-input-label>
                <x-password-input id="password" :class="$errors->has('password') ? 'is-invalid' : ''" name="password" required autocomplete="current-password" :aria-invalid="$errors->has('password') ? 'true' : null" :aria-describedby="$errors->has('password') ? 'password-error' : null" />
                <x-field-error field="password" />
            </div>

            <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                    <label class="form-check-label" for="remember">
                        {{ __('auth.remember_me') }}
                    </label>
                </div>

                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
                @endif
            </div>

            <div class="mb-3">
                <x-turnstile />
            </div>

            <button type="submit" class="btn btn-primary w-100">
                {{ __('auth.Login') }}
            </button>
        </form>

        @if (\App\Support\LoginMethods::isEnabled('email_link') || \App\Support\LoginMethods::isEnabled('sms'))
            <div class="form-divider">{{ __('auth.form_aside.or_without_password') }}</div>

            <div class="d-grid gap-2">
                @if (\App\Support\LoginMethods::isEnabled('email_link'))
                    <a href="{{ route('login.link') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-envelope" aria-hidden="true"></i> {{ __('auth.login_link.login_button') }}
                    </a>
                @endif

                @if (\App\Support\LoginMethods::isEnabled('sms'))
                    <a href="{{ route('login.phone') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-phone" aria-hidden="true"></i> {{ __('auth.phone_login.login_button') }}
                    </a>
                @endif
            </div>
        @endif
    </x-form-section>
</div>
@endsection
