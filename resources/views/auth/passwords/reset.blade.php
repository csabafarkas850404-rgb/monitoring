@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.reset_password')" :description="__('auth.form_aside.reset_intro')">
        <x-slot:aside>
            <x-form-note tone="safe" icon="lock" :title="__('auth.form_aside.password_title')">
                {{ __('auth.form_aside.password_text') }}
            </x-form-note>

            <x-form-note icon="box-arrow-in-right" :title="__('auth.form_aside.auto_login_title')">
                {{ __('auth.form_aside.auto_login_text') }}
            </x-form-note>
        </x-slot:aside>

        <form method="POST" action="{{ route('password.update') }}">
            @csrf

            <input type="hidden" name="token" value="{{ $token }}">

            <x-required-note />

            <div class="mb-3">
                <x-input-label for="email" class="form-label" required>{{ __('common.email') }}</x-input-label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email', $email) }}" required autocomplete="email" @if (! $email) autofocus @endif @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                <x-field-error field="email" />
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <x-input-label for="password" class="form-label" required>{{ __('common.password') }}</x-input-label>
                    <x-password-input id="password" :class="$errors->has('password') ? 'is-invalid' : ''" name="password" required autocomplete="new-password" :autofocus="(bool) $email" :aria-invalid="$errors->has('password') ? 'true' : null" :aria-describedby="$errors->has('password') ? 'password-requirements password-error' : 'password-requirements'" />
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

            <button type="submit" class="btn btn-primary w-100">
                {{ __('auth.reset_password') }}
            </button>
        </form>
    </x-form-section>
</div>
@endsection
