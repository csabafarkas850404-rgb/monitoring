@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('validation.attributes.password_confirmation')" :description="__('auth.confirm_password_intro')">
        <x-slot:aside>
            <x-form-note tone="safe" icon="shield-lock" :title="__('auth.form_aside.confirm_why_title')">
                {{ __('auth.form_aside.confirm_why_text') }}
            </x-form-note>

            <x-form-note icon="clock" :title="__('auth.form_aside.confirm_timeout_title')">
                {{ __('auth.form_aside.confirm_timeout_text', ['minutes' => intdiv(config('auth.password_timeout'), 60)]) }}
            </x-form-note>
        </x-slot:aside>

        <form method="POST" action="{{ route('password.confirm') }}">
            @csrf

            <x-required-note />

            <div class="mb-3">
                <x-input-label for="password" class="form-label" required>{{ __('common.password') }}</x-input-label>
                <x-password-input id="password" :class="$errors->has('password') ? 'is-invalid' : ''" name="password" required autocomplete="current-password" autofocus :aria-invalid="$errors->has('password') ? 'true' : null" :aria-describedby="$errors->has('password') ? 'password-error' : null" />
                <x-field-error field="password" />
            </div>

            <button type="submit" class="btn btn-primary w-100">
                {{ __('validation.attributes.password_confirmation') }}
            </button>

            @if (Route::has('password.request'))
                <div class="text-center mt-3">
                    <a href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
                </div>
            @endif
        </form>
    </x-form-section>
</div>
@endsection
