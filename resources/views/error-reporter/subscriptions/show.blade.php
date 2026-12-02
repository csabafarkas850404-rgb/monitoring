@extends('layouts.app')

@section('content')
    <div class="container">
        @php
            $translatedRoute = \App\Support\ErrorReporting\RouteNameTranslator::translate($subscription->reportedError->route_name);
            $isOpen = $subscription->reportedError->status->value === \App\Enums\ErrorStatus::Open->value;
        @endphp
        @include('partials.h1', ['title' => trans('error-reporter.error_prefix_text', ['route' => $translatedRoute])])

        <p>
            <span class="badge {{ $isOpen ? 'bg-warning text-dark' : 'bg-success' }}">
                <span class="visually-hidden">{{ trans('error-reporter.table_status') }}: </span>{{ $isOpen ? trans('error-reporter.status_open') : trans('error-reporter.status_resolved') }}
            </span>
        </p>

        <div class="card admin-dash-card">
            <i class="bi bi-chat-left-text admin-dash-card-icon"></i>
            <div class="card-body">
                <h6 class="text-muted mb-3">{{ trans('error-reporter.admin_response_title') }}:</h6>
                @if($subscription->resolution_message)
                    <div class="p-3 bg-body-secondary border rounded">
                        {!! nl2br(e($subscription->resolution_message)) !!}
                    </div>
                @else
                    <p class="text-secondary fst-italic mb-0">{{ trans('error-reporter.no_response_yet') }}</p>
                @endif
            </div>
        </div>

        <a href="{{ route('error-reporter.subscriptions.index') }}" class="btn btn-link px-0 mt-3">
            {{ trans('error-reporter.back_to_list') }}
        </a>
    </div>
@endsection
