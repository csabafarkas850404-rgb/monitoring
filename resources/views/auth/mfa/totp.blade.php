@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-header"><i class="bi bi-phone"></i> {{ __('mfa.totp_title') }}</div>

                <div class="card-body">
                    @if ($enrolled)
                        <p class="mb-3"><span class="badge text-bg-success"><i class="bi bi-check-circle"></i> {{ __('mfa.totp_active') }}</span></p>
                        <p class="text-muted">{{ __('mfa.totp_active_intro') }}</p>

                        @if ($canDisable)
                            <form method="POST" action="{{ route('mfa.totp.destroy') }}" data-confirm="{{ __('mfa.totp_disable_confirm') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">{{ __('mfa.totp_disable') }}</button>
                            </form>
                        @endif
                    @else
                        <p>{{ __('mfa.totp_setup_intro') }}</p>
                        <ol>
                            <li>{{ __('mfa.totp_step_install') }}</li>
                            <li>{{ __('mfa.totp_step_scan') }}</li>
                            <li>{{ __('mfa.totp_step_confirm') }}</li>
                        </ol>

                        <div class="text-center my-3">
                            <div class="d-inline-block p-2 bg-white rounded border">{!! $qrCode !!}</div>
                        </div>

                        <p class="small text-muted text-center mb-1">{{ __('mfa.totp_manual_key') }}</p>
                        <p class="text-center"><code class="fs-6 user-select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>

                        <form method="POST" action="{{ route('mfa.totp.confirm') }}">
                            @csrf
                            <div class="mb-3">
                                <x-input-label for="code" class="form-label" required>{{ __('mfa.code_label') }}</x-input-label>
                                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required
                                       class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror"
                                       @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                                <x-field-error field="code" />
                            </div>
                            <button type="submit" class="btn btn-primary w-100">{{ __('mfa.totp_enable') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
