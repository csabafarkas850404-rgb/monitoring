@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('account.phone_add_title')])
    <p class="text-muted">{{ __('account.phone_add_intro') }}</p>

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="card h-100 admin-dash-card">
                <i class="bi bi-phone admin-dash-card-icon"></i>
                <div class="card-body">

        @if ($maskedPhone === null)
            <form method="POST" action="{{ route('account.phone.send') }}">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="phone" class="form-label" required>{{ __('auth.phone_login.phone_label') }}</x-input-label>
                    <input id="phone" type="tel" class="form-control @error('phone') is-invalid @enderror" name="phone" value="{{ old('phone') }}" required autocomplete="tel" autofocus placeholder="+36 30 123 4567" aria-describedby="phone-hint @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                    <div id="phone-hint" class="form-text">{{ __('auth.phone_login.phone_hint') }}</div>
                    <x-field-error field="phone" />
                </div>

                <x-turnstile />

                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-chat-dots" aria-hidden="true"></i> {{ __('auth.phone_login.send_button') }}
                </button>
            </form>
        @else
            <p class="mb-1">{{ __('auth.phone_login.code_instructions') }}</p>
            <p class="fw-semibold">{{ $maskedPhone }}</p>

            <form method="POST" action="{{ route('account.phone.verify') }}">
                @csrf

                <div class="mb-3">
                    <x-input-label for="code" class="form-label" required>{{ __('auth.phone_login.code_label') }}</x-input-label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                           class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror"
                           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    <x-field-error field="code" />
                </div>

                <button type="submit" class="btn btn-primary w-100">{{ __('account.phone_save_button') }}</button>
            </form>

            <form method="POST" action="{{ route('account.phone.cancel') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-link p-0">{{ __('auth.phone_login.change_phone') }}</button>
            </form>
        @endif

                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <x-form-note tone="safe" icon="shield-check" :title="__('auth.phone_login.aside_privacy_title')">
                {{ __('auth.phone_login.aside_privacy_text') }}
            </x-form-note>

            <x-form-note icon="trash" :title="__('account.phone_remove_anytime_title')">
                {{ __('account.phone_remove_anytime_text') }}
            </x-form-note>
        </div>
    </div>

    <a href="{{ route('account.edit') }}" class="btn btn-link px-0 mt-3">{{ __('account.back_to_account') }}</a>
</div>
@endsection
