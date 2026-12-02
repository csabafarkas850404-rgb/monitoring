@extends('layouts.app')

@section('content')
    <div class="container">
        @include('partials.h1', ['title' => trans('error-reporter.user_dashboard_title')])
        @if ($subscriptions->isEmpty())
            <div class="card admin-dash-card">
                <i class="bi bi-bug admin-dash-card-icon"></i>
                <div class="card-body">
                    <p class="mb-0 text-muted">{{ __('common.no_data_to_display') }}</p>
                </div>
            </div>
        @else
            <div class="card admin-dash-card">
                <i class="bi bi-bug admin-dash-card-icon"></i>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" >
                        <thead class="table-light">
                        <tr>
                            <th scope="col">{{ trans('error-reporter.table_message') }}</th>
                            <th scope="col">{{ trans('error-reporter.table_date') }}</th>
                            <th scope="col">{{ trans('error-reporter.table_status') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($subscriptions as $sub)
                            @php
                                $translatedRoute = \App\Support\ErrorReporting\RouteNameTranslator::translate($sub->reportedError->route_name);
                                $rowText = trans('error-reporter.error_prefix_text', ['route' => $translatedRoute]);
                            @endphp
                            <tr>
                                <td class="position-relative">
                                    <a href="{{ route('error-reporter.subscriptions.show', $sub->id) }}" class="stretched-link text-decoration-none text-reset fw-bold" aria-label="{{ trans('error-reporter.view_details') }}: {{ $rowText }}">
                                        {{ $rowText }}
                                    </a>
                                </td>
                                <td><time datetime="{{ $sub->created_at->toIso8601String() }}">{{ $sub->created_at->format('Y-m-d H:i') }}</time></td>
                                <td>
                                    <span class="badge {{ $sub->reportedError->status->value === \App\Enums\ErrorStatus::Open->value ? 'bg-warning text-dark' : 'bg-success' }}">
                                        {{ $sub->reportedError->status->value === 'OPEN' ? trans('error-reporter.status_open') : trans('error-reporter.status_resolved') }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
