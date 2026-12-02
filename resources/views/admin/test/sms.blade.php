@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.test_sms.what')" :how="__('admin.help.test_sms.how')" :when="__('admin.help.test_sms.when')" />

    <div class="card">
        <div class="card-header">{{ __('admin.test_sms.title') }}</div>
        <div class="card-body">
            <dl class="row small mb-3">
                <dt class="col-sm-4">{{ __('admin.test_sms.driver_label') }}</dt>
                <dd class="col-sm-8"><code>{{ $driver }}</code></dd>

                @if ($driver === 'sns')
                    <dt class="col-sm-4">{{ __('admin.test_sms.region_label') }}</dt>
                    <dd class="col-sm-8"><code>{{ $region }}</code></dd>

                    <dt class="col-sm-4">{{ __('admin.test_sms.sender_label') }}</dt>
                    <dd class="col-sm-8">{{ $senderId ?: '-' }}</dd>
                @endif

                <dt class="col-sm-4">{{ __('admin.test_sms.countries_label') }}</dt>
                <dd class="col-sm-8">{{ implode(', ', $allowedCountries) }}</dd>
            </dl>

            @if ($driver === 'log')
                <div class="alert alert-info small">{{ __('admin.test_sms.log_driver_note') }}</div>
            @else
                <div class="alert alert-warning small">{{ __('admin.test_sms.sns_driver_note') }}</div>
            @endif

            <form method="POST" action="{{ route('admin.test.sms.send') }}">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="phone" class="form-label" required>{{ __('admin.test_sms.phone_label') }}</x-input-label>
                    <input type="tel" name="phone" id="phone" class="form-control @error('phone') is-invalid @enderror" maxlength="30" value="{{ old('phone') }}" required autocomplete="tel" placeholder="+36 30 123 4567">
                    <x-field-error field="phone" />
                    <div class="form-text">{{ __('admin.test_sms.phone_help') }}</div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-chat-dots"></i> {{ __('admin.test_sms.button') }}
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
