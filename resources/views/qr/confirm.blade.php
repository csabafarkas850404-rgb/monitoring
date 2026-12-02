@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('qr.title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card">
                <i class="bi bi-qr-code admin-dash-card-icon"></i>

                <div class="card-body text-center">
                    <p class="mb-2">
                        @if($monthlyLimitReached)
                            {{ __('qr.confirm_monthly_limit_reached') }}
                        @elseif($limitReached)
                            {{ __('qr.confirm_limit_reached') }}
                        @else
                            {{ __('qr.confirm_question') }}
                        @endif
                    </p>

                    <p class="text-muted small mb-4">
                        {{ __('qr.remaining_daily', ['count' => $remainingDaily]) }}
                        &middot;
                        {{ is_null($remainingMonthly) ? __('qr.remaining_monthly_unlimited') : __('qr.remaining_monthly', ['count' => $remainingMonthly]) }}
                    </p>

                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('home') }}" class="btn btn-outline-secondary">{{ __('qr.confirm_back') }}</a>
                        @unless($limitReached)
                            <a href="{{ route('qr.invite') }}" class="btn btn-primary">{{ __('qr.confirm_button') }}</a>
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
