@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.forgot_password')" :description="__('auth.form_aside.forgot_intro')">
        <x-slot:aside>
            <x-form-note icon="clock" :title="__('auth.form_aside.link_expiry_title')">
                {{ __('auth.form_aside.reset_link_expiry_text', ['minutes' => config('auth.passwords.users.expire')]) }}
            </x-form-note>

            <x-form-note tone="safe" icon="person-check" :title="__('auth.form_aside.activates_title')">
                {{ __('auth.form_aside.activates_text') }}
            </x-form-note>

            <x-form-note icon="key" :title="__('auth.form_aside.social_password_title')">
                {{ __('auth.form_aside.social_password_text') }}
            </x-form-note>
        </x-slot:aside>

        <form method="POST" action="{{ route('password.email') }}">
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
                {{ __('auth.send_password_reset_link') }}
            </button>

            <div class="text-center mt-3">
                <a href="{{ route('login') }}">{{ __('auth.form_aside.back_to_login') }}</a>
            </div>
        </form>
    </x-form-section>
</div>
@endsection
