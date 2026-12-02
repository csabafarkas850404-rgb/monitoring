{{-- A password.confirm oldal jelszó nélküli fiókoknak - lásd
     App\Http\Controllers\Auth\ConfirmPasswordController::showConfirmForm(). --}}
@extends('layouts.app')

@section('content')
<div class="container">
    <x-form-section :title="__('auth.confirm_code.title')" :description="__('auth.confirm_code.intro', ['email' => auth()->user()->email])">
        <x-slot:aside>
            <x-form-note tone="safe" icon="shield-lock" :title="__('auth.form_aside.confirm_why_title')">
                {{ __('auth.confirm_code.why_text') }}
            </x-form-note>

            <x-form-note icon="clock" :title="__('auth.form_aside.confirm_timeout_title')">
                {{ __('auth.confirm_code.timeout_text', ['minutes' => intdiv(config('auth.password_timeout'), 60)]) }}
            </x-form-note>
        </x-slot:aside>

        @if ($lockoutSeconds > 0)
            <div class="alert alert-danger">{{ __('auth.confirm_code.locked', ['minutes' => (int) ceil($lockoutSeconds / 60)]) }}</div>
        @endif

        @if (! $codeSent)
            <x-field-error field="code" />

            <ol class="list-unstyled d-grid gap-3 mb-4">
                @foreach (['step_send' => 'envelope', 'step_enter' => 'input-cursor-text', 'step_continue' => 'check-circle'] as $step => $icon)
                    <li class="d-flex align-items-start gap-3">
                        <span class="text-primary fs-4 lh-1"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <span>
                            <strong class="d-block">{{ __('auth.confirm_code.'.$step.'_title') }}</strong>
                            <span class="text-body-secondary small">{{ __('auth.confirm_code.'.$step.'_text', ['email' => auth()->user()->email, 'minutes' => config('login.confirm_code.ttl_minutes')]) }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>

            <form method="POST" action="{{ route('password.confirm.code') }}">
                @csrf
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-send" aria-hidden="true"></i> {{ __('auth.confirm_code.send') }}
                </button>
            </form>
        @else
            <p class="text-body-secondary">{{ __('auth.confirm_code.sent_hint', ['email' => auth()->user()->email, 'minutes' => config('login.confirm_code.ttl_minutes')]) }}</p>

            <form method="POST" action="{{ route('password.confirm') }}">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="code" class="form-label" required>{{ __('auth.confirm_code.code_label') }}</x-input-label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                           class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror"
                           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    <x-field-error field="code" />
                </div>

                <button type="submit" class="btn btn-primary w-100" @disabled($lockoutSeconds > 0)>
                    {{ __('auth.confirm_code.confirm') }}
                </button>
            </form>

            <form method="POST" action="{{ route('password.confirm.code') }}" class="mt-2 text-center">
                @csrf
                <button type="submit" class="btn btn-link btn-sm">{{ __('auth.confirm_code.resend') }}</button>
            </form>
        @endif
    </x-form-section>
</div>
@endsection
