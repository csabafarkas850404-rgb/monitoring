@extends('layouts.app')

@section('content')
<div class="container">
    @include('partials.h1', ['title' => __('subscription.withdrawal_title')])
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card admin-dash-card mb-4">
                <i class="bi bi-arrow-counterclockwise admin-dash-card-icon"></i>
                <div class="card-body">
                    <p>{{ __('subscription.withdrawal_intro', ['plan' => $plan->label(), 'start' => $contractStartedAt->format('Y.m.d.'), 'deadline' => $deadline->format('Y.m.d.')]) }}</p>

                    <h2 class="h6">{{ __('subscription.withdrawal_effects_title') }}</h2>
                    <ul>
                        <li>{{ __('subscription.withdrawal_effect_ends') }}</li>
                        <li>{{ __(! $automaticRefund ? 'subscription.withdrawal_effect_refund_manual' : ($prorated ? 'subscription.withdrawal_effect_refund_prorated' : 'subscription.withdrawal_effect_refund')) }}</li>
                        <li>{{ __('subscription.withdrawal_effect_email') }}</li>
                        <li>{{ __('subscription.withdrawal_effect_final') }}</li>
                    </ul>

                    <form method="POST" action="{{ route('subscription.withdrawal.store') }}" data-turbo="false">
                        @csrf
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-danger">{{ __('subscription.withdrawal_confirm_button') }}</button>
                            <a href="{{ $backUrl }}" class="btn btn-outline-secondary">{{ __('subscription.withdrawal_back') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
