@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="mb-3">
            <a href="{{ route('admin.cache-log.index') }}" class="btn btn-sm btn-secondary">&larr; {{ __('sql-cache-admin-log.back') }}</a>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h4 class="card-title">{{ $context->uri }}</h4>
                <p class="text-muted mb-0"><strong>{{ __('sql-cache-admin-log.action') }}:</strong> {{ $context->actionName ?? __('common.not_available') }}</p>
            </div>
        </div>
        <h5 class="mb-3">{{ __('sql-cache-admin-log.details') }}</h5>
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('sql-cache-admin-log.timestamp') }}</th>
                        <th scope="col">{{ __('sql-cache-admin-log.operation') }}</th>
                        <th scope="col">{{ __('sql-cache-admin-log.key') }}</th>
                        <th scope="col">{{ __('sql-cache-admin-log.tags') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($context->cacheOperations as $op)
                        <tr>
                            <td><small class="text-muted">{{ date('H:i:s', (int)$op->timestamp) }}</small></td>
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
    </div>
@endsection
