@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.login_link.title')" :description="__('auth.login_link.intro')">
        <x-slot:aside>
            <x-form-note icon="clock" :title="__('auth.form_aside.link_expiry_title')">
                {{ __('auth.login_link.aside_expiry_text', ['minutes' => config('login.email_link.ttl_minutes')]) }}
            </x-form-note>

            <x-form-note tone="safe" icon="key" :title="__('auth.login_link.aside_no_password_title')">
                {{ __('auth.login_link.aside_no_password_text') }}
            </x-form-note>

            <x-form-note tone="safe" icon="person-check" :title="__('auth.form_aside.activates_title')">
                {{ __('auth.login_link.aside_activates_text') }}
            </x-form-note>
        </x-slot:aside>

        @if ($email === null)
            <form method="POST" action="{{ route('login.link.send') }}">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                    <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    <x-field-error field="email" />
                </div>

                <div class="mb-3">
                    <x-turnstile />
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-send" aria-hidden="true"></i> {{ __('auth.login_link.send_button') }}
                </button>
            </form>
        @else
            <div class="text-center mb-4">
                <i class="bi bi-envelope-paper display-5 text-primary-emphasis" aria-hidden="true"></i>
                <h2 class="h5 mt-2">{{ __('auth.login_link.check_inbox_title') }}</h2>
                <p class="fw-semibold mb-2">{{ $email }}</p>
                <p class="mb-0">{{ __('auth.login_link.check_inbox_text') }}</p>
            </div>

            <x-field-error field="email" />

            <div class="d-flex flex-wrap justify-content-between gap-2">
                <form method="POST" action="{{ route('login.link.resend') }}">
                    @csrf
                    <button type="submit" class="btn btn-link p-0" @disabled($resendSeconds > 0)>{{ __('auth.login_link.resend_button') }}</button>
                </form>

                <form method="POST" action="{{ route('login.link.reset') }}">
                    @csrf
                    <button type="submit" class="btn btn-link p-0">{{ __('auth.login_link.change_email') }}</button>
                </form>
            </div>
        @endif

        <div class="text-center mt-3">
            <a href="{{ route('login') }}">{{ __('auth.form_aside.back_to_login') }}</a>
        </div>

        <x-data-processing-notice method="email_link" />
    </x-form-section>
</div>
@endsection
