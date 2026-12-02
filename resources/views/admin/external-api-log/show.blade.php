@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="mb-3">
            <a href="{{ route('admin.external-api-log.index') }}" class="btn btn-sm btn-secondary">{{ __('admin.external_api_log.back') }}</a>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h4 class="card-title">{{ $context->uri }}</h4>
                <p class="text-muted mb-0"><strong>{{ __('admin.external_api_log.action') }}:</strong> {{ $context->actionName ?? __('common.not_available') }}</p>
            </div>
        </div>
        <h5 class="mb-3">{{ __('admin.external_api_log.details') }}</h5>
        @if($context->entriesOmitted > 0)
            <div class="alert alert-warning">{{ __('admin.external_api_log.entries_omitted', ['count' => $context->entriesOmitted, 'shown' => count($context->entries)]) }}</div>
        @endif
        @foreach($context->entries as $entry)
            <div class="card mb-3 border-start border-3 @if($entry->error) border-danger @else border-primary @endif">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2 flex-wrap gap-2">
                        <span>
                            <span class="badge {{ $entry->service === 'stripe' ? 'bg-primary' : 'bg-success' }}">{{ ucfirst($entry->service) }}</span>
                            <span class="badge {{ $entry->direction === 'incoming' ? 'bg-warning text-dark' : 'bg-light text-dark border' }}">
                                {{ $entry->direction === 'incoming' ? __('admin.external_api_log.direction_incoming') : __('admin.external_api_log.direction_outgoing') }}
                            </span>
                            <span class="badge bg-secondary">{{ $entry->method }}</span>
                            @if($entry->responseStatus)
                                <span class="badge {{ $entry->responseStatus >= 400 ? 'bg-danger' : 'bg-success' }}">{{ $entry->responseStatus }}</span>
                            @endif
                            @if($entry->ipAddress)
                                <span class="badge bg-light text-dark border text-monospace">{{ $entry->ipAddress }}</span>
                            @endif
                        </span>
                        <span class="badge bg-light text-dark">{{ number_format($entry->timeMs, 2) }} ms</span>
                    </div>

                    <div class="small text-muted mb-2 text-break"><code>{{ $entry->url }}</code></div>

                    @if($entry->error)
                        <div class="alert alert-danger mb-2">
                            <strong>{{ __('admin.external_api_log.error') }}:</strong> {{ $entry->error }}
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-6">
                            <div class="small text-muted mb-1">{{ __('admin.external_api_log.request_headers') }}</div>
                            <pre class="bg-dark text-light p-3 rounded mb-2 small"><code>{{ json_encode($entry->requestHeaders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>

                            <div class="small text-muted mb-1">{{ __('admin.external_api_log.request_body') }}</div>
                            @if($entry->requestBody)
                                <pre class="bg-dark text-light p-3 rounded mb-2 small">{{ $entry->requestBody }}</pre>
                            @else
                                <p class="text-muted small mb-2">{{ __('admin.external_api_log.no_body') }}</p>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted mb-1">{{ __('admin.external_api_log.response_headers') }}</div>
                            @if(!empty($entry->responseHeaders))
                                <pre class="bg-light p-3 rounded mb-2 border small"><code>{{ json_encode($entry->responseHeaders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
                            @else
                                <p class="text-muted small mb-2">{{ __('admin.external_api_log.no_headers') }}</p>
                            @endif

                            <div class="small text-muted mb-1">{{ __('admin.external_api_log.response_body') }}</div>
                            @if($entry->responseBody)
                                <pre class="bg-light p-3 rounded mb-0 border small">{{ $entry->responseBody }}</pre>
                            @else
                                <p class="text-muted small mb-0">{{ __('admin.external_api_log.no_body') }}</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
