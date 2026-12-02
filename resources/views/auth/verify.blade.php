@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.verify_email.heading')" :description="__('auth.form_aside.verify_intro')">
        <x-slot:aside>
            <x-form-note icon="clock" :title="__('auth.form_aside.link_expiry_title')">
                {{ __('auth.form_aside.verify_link_expiry_text', ['minutes' => config('auth.verification.expire', 60)]) }}
            </x-form-note>

            <x-form-note tone="safe" icon="shield-check" :title="__('auth.form_aside.verify_why_title')">
                {{ __('auth.form_aside.verify_why_text') }}
            </x-form-note>

            <x-form-note icon="hourglass-split" :title="__('auth.form_aside.verify_deletion_title')">
                {{ __('auth.form_aside.verify_deletion_text', ['days' => config('auth.verification.delete_unverified_after_days')]) }}
            </x-form-note>
        </x-slot:aside>

        @if (session('resent'))
            <div class="alert alert-success" role="alert">
                {{ __('auth.verify_email.resent') }}
            </div>
        @endif

        <div class="text-center mb-4">
            <i class="bi bi-envelope-check display-5 text-primary-emphasis" aria-hidden="true"></i>
            <p class="mt-2 mb-1">{{ __('auth.form_aside.verify_sent_to') }}</p>
            <p class="fw-semibold mb-0">{{ auth()->user()->email }}</p>
        </div>

        <p>{{ __('auth.verify_email.check_inbox') }}</p>

        <form method="POST" action="{{ route('verification.resend') }}">
            @csrf
            <p class="mb-2 text-body-secondary small">{{ __('auth.verify_email.not_received') }}:</p>
            <button type="submit" class="btn btn-primary w-100">{{ __('auth.form_aside.verify_resend_button') }}</button>
        </form>

        <p class="mb-0 mt-3 small text-body-secondary">
            {{ __('auth.verify_email.not_found_in_spam') }}
            <a href="{{ route('password.request') }}">{{ __('auth.verify_email.activate_via_reset') }}</a>.
        </p>
    </x-form-section>
</div>
@endsection
