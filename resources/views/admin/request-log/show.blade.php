@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="mb-3">
            <a href="{{ route('admin.request-log.index') }}" class="btn btn-sm btn-secondary">{{ __('admin.request_log.back') }}</a>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h4 class="card-title">{{ $context->uri }}</h4>
                <p class="text-muted mb-0"><strong>{{ __('admin.request_log.action') }}:</strong> {{ $context->actionName ?? __('common.not_available') }}</p>
            </div>
        </div>

        <h5 class="mb-3 text-primary-emphasis">{{ __('admin.request_log.mysql_section') }}</h5>
        @forelse($context->queries as $query)
            <div class="card mb-3 border-start border-primary border-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span>
                            <span class="badge bg-light text-dark text-monospace">{{ date('H:i:s', (int) $query->timestamp) }}</span>
                            <span class="badge bg-secondary">{{ $query->connectionName }}</span>
                        </span>
                        <span class="badge bg-primary">{{ number_format($query->timeMs, 2) }} ms</span>
                    </div>
                    <pre class="bg-dark text-light p-3 rounded mb-2"><code>{{ $query->sql }}</code></pre>
                    @if(!empty($query->bindings))
                        <div class="small text-muted"><strong>{{ __('admin.request_log.bindings') }}:</strong> {{ json_encode($query->bindings) }}</div>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-muted small mb-4">{{ __('admin.request_log.no_mysql') }}</p>
        @endforelse

        <h5 class="mb-3 mt-4 text-success">{{ __('admin.request_log.cache_section') }}</h5>
        @if(empty($context->cacheOperations))
            <p class="text-muted small mb-4">{{ __('admin.request_log.no_cache') }}</p>
        @else
            <div class="card mb-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('admin.dynamodb_log.timestamp') }}</th>
                            <th scope="col">{{ __('admin.request_log.operation') }}</th>
                            <th scope="col">{{ __('admin.request_log.key') }}</th>
                            <th scope="col">{{ __('admin.request_log.tags') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($context->cacheOperations as $op)
                            <tr>
                                <td><small class="text-muted">{{ date('H:i:s', (int) $op->timestamp) }}</small></td>
                                <td>
                                    <span class="badge @if($op->action->value === 'hit') bg-success @elseif($op->action->value === 'missed') bg-danger @else bg-warning text-dark @endif">
                                        {{ strtoupper($op->action->value) }}
                                    </span>
                                </td>
                                <td><code>{{ $op->key }}</code></td>
                                <td>
                                    @foreach($op->tags as $tag)
                                        <span class="badge bg-light text-dark border">{{ $tag }}</span>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <h5 class="mb-3 mt-4 text-warning">{{ __('admin.request_log.dynamodb_section') }}</h5>
        @if(!$dynamoContext || empty($dynamoContext->operations))
            <p class="text-muted small mb-0">{{ __('admin.request_log.no_dynamodb') }}</p>
        @else
            @foreach($dynamoContext->operations as $operation)
                <div class="card mb-3 border-start border-3 @if($operation->error) border-danger @else border-warning @endif">
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>
                                <span class="badge bg-warning text-dark">{{ $operation->operation }}</span>
                                @if($operation->table)
                                    <span class="badge bg-light text-dark border">{{ __('admin.request_log.table') }}: {{ $operation->table }}</span>
                                @endif
                            </span>
                            <span class="badge bg-light text-dark">{{ number_format($operation->timeMs, 2) }} ms</span>
                        </div>

                        @if($operation->error)
                            <div class="alert alert-danger mb-2">
                                <strong>{{ __('admin.request_log.error') }}:</strong> {{ $operation->error }}
                            </div>
                        @endif

                        @if(!empty($operation->params))
                            <pre class="bg-dark text-light p-3 rounded mb-0"><code>{{ json_encode($operation->params, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</code></pre>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif
    </div>
@endsection
