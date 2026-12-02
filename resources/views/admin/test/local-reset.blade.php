@extends('layouts.app')

@section('content')
<div class="container">
    <x-admin-help :what="__('admin.help.test_local_reset.what')" :how="__('admin.help.test_local_reset.how')" :when="__('admin.help.test_local_reset.when')" />

    <div class="card border-danger">
        <div class="card-header text-danger">{{ __('admin.test_local_reset.title') }}</div>
        <div class="card-body">
            <div class="alert alert-danger small">{{ __('admin.test_local_reset.warning') }}</div>

            <ul class="small">
                <li>{{ __('admin.test_local_reset.list_mysql') }}</li>
                <li>{{ __('admin.test_local_reset.list_dynamodb') }}</li>
                <li>{{ __('admin.test_local_reset.list_redis') }}</li>
                <li>{{ __('admin.test_local_reset.list_admin', ['email' => $adminEmail]) }}</li>
                <li>{{ __('admin.test_local_reset.list_kept') }}</li>
            </ul>

            <form method="POST" action="{{ route('admin.test.local-reset.reset') }}" onsubmit="return confirm(@js(__('admin.test_local_reset.confirm')))">
                @csrf

                <fieldset class="mb-3">
                    <legend class="form-label fs-6 fw-bold">{{ __('admin.test_local_reset.legal_legend') }}</legend>

                    @php
                        $defaultLegalMode = old('legal_mode', $legalRowCount > 0 ? 'keep' : 'seed');
                    @endphp

                    @foreach (['keep', 'seed', 'none'] as $mode)
                        <div class="form-check">
                            <input type="radio" name="legal_mode" id="legal_mode_{{ $mode }}" class="form-check-input" value="{{ $mode }}" @checked($defaultLegalMode === $mode)>
                            <label for="legal_mode_{{ $mode }}" class="form-check-label">{{ __('admin.test_local_reset.legal_'.$mode.'_label') }}</label>
                            <div class="form-text">{{ __('admin.test_local_reset.legal_'.$mode.'_help') }}</div>
                        </div>
                    @endforeach
                </fieldset>

                <button type="submit" class="btn btn-danger">
                    <i class="bi bi-trash3"></i> {{ __('admin.test_local_reset.button') }}
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
