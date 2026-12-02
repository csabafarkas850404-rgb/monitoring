@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.test_social_login.what')" :how="__('admin.help.test_social_login.how')" :when="__('admin.help.test_social_login.when')" />

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-header">{{ __('admin.test_social_login.title') }}</div>
        <div class="card-body">
            <div class="alert alert-warning small">{{ __('admin.test_social_login.warning') }}</div>

            <form method="POST" action="{{ route('admin.test.social-login.success') }}" id="social-login-test-form">
                @csrf

                <x-required-note />

                <div class="mb-3">
                    <x-input-label for="provider" class="form-label" required>{{ __('admin.test_social_login.provider_label') }}</x-input-label>
                    <select name="provider" id="provider" class="form-select" required>
                        @foreach ($providers as $provider)
                            <option value="{{ $provider }}" @selected(old('provider') === $provider)>{{ ucfirst($provider) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <x-input-label for="provider_user_id" class="form-label" required>{{ __('admin.test_social_login.provider_user_id_label') }}</x-input-label>
                    <input type="text" name="provider_user_id" id="provider_user_id" class="form-control" maxlength="255" value="{{ old('provider_user_id', $suggestedProviderUserId) }}" required>
                    <div class="form-text">{{ __('admin.test_social_login.provider_user_id_help') }}</div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">{{ __('admin.test_social_login.email_label') }}</label>
                    <input type="email" name="email" id="email" class="form-control" maxlength="255" value="{{ old('email') }}">
                    <div class="form-text">{{ __('admin.test_social_login.email_help') }}</div>
                </div>

                <div class="mb-3 form-check">
                    <input type="checkbox" name="email_verified" id="email_verified" class="form-check-input" value="1" @checked(old('email_verified'))>
                    <label for="email_verified" class="form-check-label">{{ __('admin.test_social_login.email_verified_label') }}</label>
                    <div class="form-text">{{ __('admin.test_social_login.email_verified_help') }}</div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success">
                        {{ __('admin.test_social_login.success_button') }}
                    </button>
                    <button type="submit" formaction="{{ route('admin.test.social-login.failure') }}" class="btn btn-danger">
                        {{ __('admin.test_social_login.failure_button') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
