@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-header"><i class="bi bi-shield-lock"></i> {{ __('mfa.title') }}</div>

                <div class="card-body">
                    <p class="text-muted">{{ __('mfa.intro') }}</p>

                    @if (count($methods) > 1)
                        <ul class="nav nav-pills nav-fill mb-3">
                            @foreach ($methods as $method)
                                <li class="nav-item">
                                    <a class="nav-link {{ $method === $activeMethod ? 'active' : '' }}" @if ($method === $activeMethod) aria-current="page" @endif
                                       href="{{ route('mfa.challenge', ['method' => $method]) }}">
                                        <i class="bi {{ $method === 'totp' ? 'bi-phone' : 'bi-envelope' }}"></i> {{ __('mfa.methods.'.$method) }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($lockoutSeconds > 0)
                        <div class="alert alert-danger">{{ __('mfa.locked', ['minutes' => (int) ceil($lockoutSeconds / 60)]) }}</div>
                    @endif

                    @if ($activeMethod === 'email' && ! $emailCodeSent)
                        <p>{{ __('mfa.email_instructions', ['email' => auth()->user()->email]) }}</p>
                        <form method="POST" action="{{ route('mfa.email.send') }}">
                            @csrf
                            <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> {{ __('mfa.send_email') }}</button>
                        </form>
                    @else
                        <p>{{ $activeMethod === 'totp' ? __('mfa.totp_instructions') : __('mfa.email_code_instructions') }}</p>

                        <form method="POST" action="{{ route('mfa.verify') }}">
                            @csrf
                            <input type="hidden" name="method" value="{{ $activeMethod }}">

                            <div class="mb-3">
                                <x-input-label for="code" class="form-label" required>{{ __('mfa.code_label') }}</x-input-label>
                                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                                       class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror"
                                       @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                                <x-field-error field="code" />
                            </div>

                            <button type="submit" class="btn btn-primary w-100" @disabled($lockoutSeconds > 0)>{{ __('mfa.verify') }}</button>
                        </form>

                        @if ($activeMethod === 'email')
                            <form method="POST" action="{{ route('mfa.email.send') }}" class="mt-2 text-center">
                                @csrf
                                <button type="submit" class="btn btn-link btn-sm">{{ __('mfa.resend_email') }}</button>
                            </form>
                        @endif
                    @endif

                    <hr>
                    <form method="POST" action="{{ route('logout') }}" class="text-center">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm text-muted">{{ __('mfa.logout') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
