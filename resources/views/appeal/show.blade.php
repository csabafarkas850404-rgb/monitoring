@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            @include('partials.h1', ['title' => __('appeal.title')])

            <div class="card admin-dash-card">
                <i class="bi bi-shield-exclamation admin-dash-card-icon"></i>
                <div class="card-body">
                    <p>{{ __('appeal.intro') }}</p>
                    <blockquote class="blockquote bg-light p-3 border-start border-danger border-4">
                        {{ $user->suspension_reason ?: __('appeal.no_reason') }}
                    </blockquote>

                    @if($hasSubscription)
                        <div class="alert alert-info small" role="note">{{ __('appeal.billing_notice', ['days' => config('moderation.suspension_cancel_after_days')]) }}</div>
                    @endif
                    @if($canWithdraw)
                        <div class="alert alert-warning small" role="note">
                            {{ __('appeal.withdrawal_notice') }}
                            <a href="{{ route('subscription.withdrawal.show') }}">{{ __('appeal.withdrawal_link') }}</a>
                        </div>
                    @endif

                    @if($pendingAppeal)
                        <h5 class="mt-4">{{ __('appeal.pending_title') }}</h5>
                        <p class="text-muted">{{ __('appeal.pending_intro') }}</p>
                        <blockquote class="blockquote bg-light p-3">{{ $pendingAppeal->message }}</blockquote>
                    @else
                        @if($lastDecidedAppeal?->admin_response)
                            <h5 class="mt-4">{{ __('appeal.previous_decision_title') }}</h5>
                            <blockquote class="blockquote bg-light p-3">{{ $lastDecidedAppeal->admin_response }}</blockquote>
                        @endif
                        <h5 class="mt-4">{{ __('appeal.form_intro') }}</h5>
                        <form action="{{ route('appeal.store') }}" method="POST" class="mt-3">
                            @csrf
                            <x-required-note />
                            <div class="mb-3">
                                <x-input-label for="message" class="form-label" required>{{ __('appeal.message_label') }}</x-input-label>
                                <textarea name="message" id="message" class="form-control @error('message') is-invalid @enderror" rows="4" required @error('message') aria-invalid="true" aria-describedby="message-error" @enderror>{{ old('message') }}</textarea>
                                <x-field-error field="message" class="d-block" />
                            </div>
                            <button type="submit" class="btn btn-primary">{{ __('appeal.submit') }}</button>
                        </form>
                    @endif

                    <form action="{{ route('logout') }}" method="POST" class="mt-4">
                        @csrf
                        <button type="submit" class="btn btn-link text-muted p-0">{{ __('appeal.logout') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
