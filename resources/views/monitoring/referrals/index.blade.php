@extends('layouts.app')

@section('content')
<div class="container">
    <x-page-header :title="__('monitoring.referrals.title')" :description="__('monitoring.referrals.description')" />

    <div class="card mb-4">
        <div class="card-body">
            <label for="referral-link" class="form-label fw-semibold">{{ __('monitoring.referrals.link_label') }}</label>
            <div class="input-group">
                <input type="text" id="referral-link" class="form-control user-select-all" value="{{ $link }}" readonly>
                <button type="button" class="btn btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('referral-link').value)"><i class="bi bi-clipboard" aria-hidden="true"></i> {{ __('monitoring.referrals.copy') }}</button>
            </div>
            <div class="form-text">{{ __('monitoring.referrals.rule') }}</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-6 col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.referrals.invited') }}</div><div class="fs-3 fw-semibold">{{ $stats['invited'] }}</div></div></div></div>
        <div class="col-6 col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">{{ __('monitoring.referrals.paying') }}</div><div class="fs-3 fw-semibold">{{ $stats['paying'] }}</div></div></div></div>
        <div class="col-12 col-md-4">
            <div class="card h-100"><div class="card-body">
                <div class="small text-body-secondary">{{ __('monitoring.referrals.credit') }}</div>
                @forelse ($stats['credit'] as $currency => $amount)
                    <div class="fs-3 fw-semibold">{{ number_format($amount / 100, 2, '.', ' ') }} {{ $currency }}</div>
                @empty
                    <div class="fs-3 fw-semibold">–</div>
                @endforelse
            </div></div>
        </div>
    </div>

    <p class="mt-3 mb-0"><a href="{{ route('partners.show') }}">{{ __('monitoring.partners.referrals_hint') }}</a></p>

    @if ($stats['held'] > 0)
        <div class="alert alert-info mt-3 mb-0" role="status">{{ trans_choice('monitoring.referrals.held', $stats['held'], ['count' => $stats['held']]) }}</div>
    @endif
</div>
@endsection
