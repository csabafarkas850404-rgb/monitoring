@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.phone_login.title')" :description="__('auth.phone_login.intro')">
        <x-slot:aside>
            <x-form-note tone="safe" icon="shield-check" :title="__('auth.phone_login.aside_privacy_title')">
                {{ __('auth.phone_login.aside_privacy_text') }}
            </x-form-note>

            <x-form-note icon="person-plus" :title="__('auth.phone_login.aside_new_title')">
                {{ __('auth.phone_login.aside_new_text') }}
            </x-form-note>

            <x-form-note icon="clock" :title="__('auth.form_aside.link_expiry_title')">
                {{ __('auth.phone_login.aside_expiry_text', ['minutes' => config('login.sms.ttl_minutes')]) }}
            </x-form-note>
        </x-slot:aside>

        @if ($maskedPhone === null)
            <form method="POST" action="{{ route('login.phone.send') }}">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="phone" class="form-label" required>{{ __('auth.phone_login.phone_label') }}</x-input-label>
                    <input id="phone" type="tel" class="form-control @error('phone') is-invalid @enderror" name="phone" value="{{ old('phone') }}" required autocomplete="tel" autofocus placeholder="+36 30 123 4567" aria-describedby="phone-hint @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                    <div id="phone-hint" class="form-text">{{ __('auth.phone_login.phone_hint') }}</div>
                    <x-field-error field="phone" />
                </div>

                <div class="mb-3">
                    <x-turnstile />
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-chat-dots" aria-hidden="true"></i> {{ __('auth.phone_login.send_button') }}
                </button>
            </form>
        @else
            <p class="mb-1">{{ __('auth.phone_login.code_instructions') }}</p>
            <p class="fw-semibold">{{ $maskedPhone }}</p>

            <form method="POST" action="{{ route('login.phone.verify') }}">
                @csrf

                <div class="mb-3">
                    <x-input-label for="code" class="form-label" required>{{ __('auth.phone_login.code_label') }}</x-input-label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                           class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror"
                           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    <x-field-error field="code" />
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label" for="remember">{{ __('auth.remember_me') }}</label>
                </div>

                <button type="submit" class="btn btn-primary w-100">{{ __('auth.phone_login.continue_button') }}</button>
            </form>

            <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
                <form method="POST" action="{{ route('login.phone.resend') }}">
                    @csrf
                    <button type="submit" class="btn btn-link p-0" @disabled($resendSeconds > 0)>{{ __('auth.phone_login.resend_button') }}</button>
                    <x-turnstile />
                </form>

                <form method="POST" action="{{ route('login.phone.reset') }}">
                    @csrf
                    <button type="submit" class="btn btn-link p-0">{{ __('auth.phone_login.change_phone') }}</button>
                </form>
            </div>
        @endif

        <div class="text-center mt-3">
            <a href="{{ route('login') }}">{{ __('auth.form_aside.back_to_login') }}</a>
        </div>

        <x-data-processing-notice method="sms" />
    </x-form-section>
</div>
@endsection
