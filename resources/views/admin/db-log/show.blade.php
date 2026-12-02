@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="mb-3">
            <a href="{{ route('admin.db-log.index') }}" class="btn btn-sm btn-secondary">&larr; {{ __('sql-cache-admin-log.back') }}</a>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h4 class="card-title">{{ $context->uri }}</h4>
                <p class="text-muted mb-0"><strong>{{ __('sql-cache-admin-log.action') }}:</strong> {{ $context->actionName ?? __('common.not_available') }}</p>
            </div>
        </div>
        <h5 class="mb-3">{{ __('sql-cache-admin-log.details') }}</h5>
        @foreach($context->queries as $query)
            <div class="card mb-3 border-start border-primary border-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>
                            <span class="badge bg-light text-dark text-monospace">{{ date('H:i:s', (int)$query->timestamp) }}</span>
                            <span class="badge bg-secondary">{{ $query->connectionName }}</span>
                        </span>
                        <span class="badge bg-primary">{{ number_format($query->timeMs, 2) }} ms</span>
                    </div>
                    <pre class="bg-dark text-light p-3 rounded mb-2"><code>{{ $query->sql }}</code></pre>
                    @if(!empty($query->bindings))
                        <div class="small text-muted"><strong>{{ __('sql-cache-admin-log.bindings') }}:</strong> {{ json_encode($query->bindings) }}</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endsection
