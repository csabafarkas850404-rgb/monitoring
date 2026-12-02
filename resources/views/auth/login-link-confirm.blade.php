@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.login_link.confirm_title')" :description="__('auth.login_link.confirm_intro')">
        <x-slot:aside>
            <x-form-note icon="hand-index" :title="__('auth.login_link.aside_confirm_why_title')">
                {{ __('auth.login_link.aside_confirm_why_text') }}
            </x-form-note>
        </x-slot:aside>

        @if ($user)
            <p class="mb-1">{{ __('auth.login_link.confirm_as') }}</p>
            <p class="fw-semibold">{{ $user->email }}</p>

            @unless ($user->hasVerifiedEmail())
                <div class="alert alert-info" role="alert">{{ __('auth.login_link.activates_on_login') }}</div>
            @endunless

            <form method="POST" action="{{ route('login.link.consume', ['token' => $token]) }}">
                @csrf

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label" for="remember">{{ __('auth.remember_me') }}</label>
                </div>

                <button type="submit" class="btn btn-primary w-100">{{ __('auth.login_link.confirm_button') }}</button>
            </form>
        @else
            <div class="alert alert-warning" role="alert">{{ __('auth.login_link.invalid') }}</div>

            <a href="{{ route('login.link') }}" class="btn btn-primary w-100">{{ __('auth.login_link.request_new') }}</a>
        @endif
    </x-form-section>
</div>
@endsection
