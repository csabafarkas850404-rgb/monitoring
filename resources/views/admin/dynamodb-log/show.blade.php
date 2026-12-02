@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="mb-3">
            <a href="{{ route('admin.dynamodb-log.index') }}" class="btn btn-sm btn-secondary">{{ __('admin.dynamodb_log.back') }}</a>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h4 class="card-title">{{ $context->uri }}</h4>
                <p class="text-muted mb-0"><strong>{{ __('admin.dynamodb_log.action') }}:</strong> {{ $context->actionName ?? __('common.not_available') }}</p>
            </div>
        </div>
        <h5 class="mb-3">{{ __('admin.dynamodb_log.details') }}</h5>
        @foreach($context->operations as $operation)
            <div class="card mb-3 border-start border-3 @if($operation->error) border-danger @else border-primary @endif">
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>
                            <span class="badge bg-primary">{{ $operation->operation }}</span>
                            @if($operation->table)
                                <span class="badge bg-light text-dark border">{{ __('admin.dynamodb_log.table') }}: {{ $operation->table }}</span>
                            @endif
                        </span>
                        <span class="badge bg-light text-dark">{{ number_format($operation->timeMs, 2) }} ms</span>
                    </div>

                    @if($operation->error)
                        <div class="alert alert-danger mb-2">
                            <strong>{{ __('admin.dynamodb_log.error') }}:</strong> {{ $operation->error }}
                        </div>
                    @endif

                    <div class="small text-muted mb-1">{{ __('admin.dynamodb_log.params') }}</div>
                    @if(empty($operation->params))
                        <p class="text-muted small mb-2">{{ __('admin.dynamodb_log.no_params') }}</p>
                    @else
                        <pre class="bg-dark text-light p-3 rounded mb-2"><code>{{ json_encode($operation->params, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
                    @endif

                    @if($operation->resultMeta)
                        <div class="small text-muted mb-1">{{ __('admin.dynamodb_log.result') }}</div>
                        <pre class="bg-light p-3 rounded mb-0 border"><code>{{ json_encode($operation->resultMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endsection
